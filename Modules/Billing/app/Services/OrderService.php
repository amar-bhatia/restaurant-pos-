<?php

namespace Modules\Billing\Services;

use App\Core\Enums\OrderType;
use App\Core\Models\Outlet;
use App\Core\Support\Audit;
use App\Core\Support\CurrentContext;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Enums\OrderStatus;
use Modules\Billing\Enums\PaymentMethod;
use Modules\Billing\Models\Kot;
use Modules\Billing\Models\Order;
use Modules\Billing\Models\OrderItem;
use Modules\Billing\Models\Payment;
use Modules\Billing\Printing\TicketSpool;
use Modules\Setup\Models\DiningTable;

/**
 * The order lifecycle: open → add lines → KOT → bill → settle (or cancel).
 *
 * Prices, names and taxes are always taken from the menu on the server; the billing screen only sends
 * item ids and quantities. Lines become immutable once they are in a KOT: after that they can only be
 * cancelled, which prints a cancellation slip in the kitchen.
 */
class OrderService
{
    public function __construct(
        protected BillCalculator $calculator,
        protected BusinessDayService $days,
        protected Sequence $sequence,
        protected LineBuilder $lines,
        protected TicketSpool $spool,
        protected CurrentContext $context,
    ) {}

    /** @param array{order_type: string, table_id?: ?string, pax?: ?int, customer_name?: ?string, customer_phone?: ?string, customer_address?: ?string, notes?: ?string} $data */
    public function open(array $data, User $user): Order
    {
        $type = OrderType::from($data['order_type']);
        $table = null;

        if ($type === OrderType::DineIn) {
            $table = DiningTable::forOutlet()->where('is_active', true)->find($data['table_id'] ?? null)
                ?? throw new BillingException('Choose a table for a dine-in order.');

            if (Order::forOutlet()->running()->where('table_id', $table->id)->exists()) {
                throw new BillingException("Table {$table->name} already has a running order.");
            }
        }

        return DB::transaction(function () use ($data, $user, $type, $table) {
            $day = $this->days->current($user);
            $outlet = $this->outlet();
            $chargeService = in_array($type->value, $outlet->setting('service_charge_order_types') ?? [], true);

            return Order::create([
                'business_day_id' => $day->id,
                'business_date' => $day->business_date,
                'order_no' => $this->sequence->next("order:{$outlet->id}:{$day->business_date->toDateString()}"),
                'order_type' => $type,
                'status' => OrderStatus::Open,
                'table_id' => $table?->id,
                'area_id' => $table?->area_id,
                'pax' => $data['pax'] ?? null,
                'customer_name' => $data['customer_name'] ?? null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'customer_address' => $data['customer_address'] ?? null,
                'notes' => $data['notes'] ?? null,
                'captain_id' => $user->id,
                'created_by' => $user->id,
                'prices_include_tax' => (bool) $outlet->setting('prices_include_tax'),
                'service_charge_percent' => $chargeService ? (float) $outlet->setting('service_charge_percent') : 0,
            ]);
        });
    }

    /** Update customer / pax details on a running order. */
    public function updateDetails(Order $order, array $data): Order
    {
        $this->ensureRunning($order);
        $order->update(array_intersect_key($data, array_flip(['pax', 'customer_name', 'customer_phone', 'customer_address', 'customer_gstin', 'notes'])));

        return $order;
    }

    /**
     * Add new (not yet sent) lines.
     *
     * @param  list<array{item_id: string, variation_id?: ?string, quantity: float, addon_ids?: list<string>, note?: ?string}>  $lines
     */
    public function addLines(Order $order, array $lines, User $user): Collection
    {
        $this->ensureStatus($order, OrderStatus::Open, 'Reopen the bill before adding items.');

        if ($lines === []) {
            return collect();
        }

        $built = $this->lines->build($lines, $order->outlet_id, $order->area_id, $order->order_type->value);

        return DB::transaction(function () use ($order, $built, $user) {
            $created = collect($built)->map(fn (array $attributes) => OrderItem::create($attributes + [
                'order_id' => $order->id,
                'created_by' => $user->id,
            ]));

            $this->recalculate($order);

            return $created;
        });
    }

    /** Remove a line that has not been sent to the kitchen yet. */
    public function removeUnsentLine(Order $order, OrderItem $line): void
    {
        $this->ensureStatus($order, OrderStatus::Open);
        throw_if($line->order_id !== $order->id, BillingException::class, 'That item is not on this order.');
        throw_if($line->isSent(), BillingException::class, 'This item is already in the kitchen. Cancel it instead.');

        $line->forceDelete();
        $this->recalculate($order);
    }

    /** Send every unsent line to the kitchen: one KOT per station. */
    public function sendKot(Order $order, User $user): Collection
    {
        $this->ensureStatus($order, OrderStatus::Open);

        $kots = DB::transaction(function () use ($order, $user) {
            $pending = $order->items()->whereNull('kot_id')->get();
            $kots = collect();

            foreach ($pending->groupBy(fn ($line) => $line->station_id ?? '') as $stationId => $lines) {
                $kot = Kot::create([
                    'order_id' => $order->id,
                    'kot_no' => $this->nextKotNo($order),
                    'type' => 'new',
                    'station_id' => $stationId ?: null,
                    'lines' => $lines->map(fn ($l) => $this->kotLine($l, (float) $l->quantity))->values()->all(),
                    'created_by' => $user->id,
                ]);

                // Per-row saves so model events (audit, timestamps) fire for each line.
                $lines->each(fn (OrderItem $line) => $line->update(['kot_id' => $kot->id]));
                $kots->push($kot);
            }

            return $kots;
        });

        $kots->each(fn (Kot $kot) => $this->spool->kot($kot));

        return $kots;
    }

    /** Cancel all or part of a line. Sent lines print a cancellation slip for their station. */
    public function cancelLine(Order $order, OrderItem $line, float $quantity, string $reason, User $user): void
    {
        $this->ensureStatus($order, OrderStatus::Open, 'Reopen the bill before cancelling items.');
        throw_if($line->order_id !== $order->id, BillingException::class, 'That item is not on this order.');

        if (! $line->isSent()) {
            $this->removeUnsentLine($order, $line);

            return;
        }

        $quantity = min($quantity, $line->activeQuantity());
        throw_if($quantity <= 0, BillingException::class, 'Nothing left to cancel on this item.');

        $kot = DB::transaction(function () use ($order, $line, $quantity, $reason, $user) {
            $line->update(['cancelled_quantity' => (float) $line->cancelled_quantity + $quantity]);

            $kot = Kot::create([
                'order_id' => $order->id,
                'kot_no' => $this->nextKotNo($order),
                'type' => 'cancel',
                'station_id' => $line->station_id,
                'lines' => [$this->kotLine($line, $quantity)],
                'reason' => $reason,
                'created_by' => $user->id,
            ]);

            Audit::log('kot.item_cancelled', $order, $reason, ['item' => $line->name, 'quantity' => $quantity]);
            $this->recalculate($order);

            return $kot;
        });

        $this->spool->kot($kot);
    }

    /**
     * @param  'percent'|'amount'|null  $type  null removes the discount
     */
    public function applyDiscount(Order $order, ?string $type, float $value, ?string $reason, User $user): Order
    {
        $this->ensureStatus($order, OrderStatus::Open, 'Reopen the bill to change the discount.');

        if ($type !== null && $value > 0 && ! $user->can('billing.discount_unlimited')) {
            $limit = (float) $this->outlet()->setting('max_discount_percent');
            $base = (float) $order->sub_total;
            $percent = $type === 'percent' ? $value : ($base > 0 ? $value / $base * 100 : 0);

            if ($percent > $limit + 0.001) {
                throw new BillingException("You can give at most {$limit}% discount. Ask a manager for more.");
            }
        }

        $order->update([
            'discount_type' => $value > 0 ? $type : null,
            'discount_value' => $value > 0 ? $value : 0,
            'discount_reason' => $value > 0 ? $reason : null,
        ]);

        if ($value > 0) {
            Audit::log('bill.discount', $order, $reason, ['type' => $type, 'value' => $value]);
        }

        return $this->recalculate($order);
    }

    public function setComplimentary(Order $order, OrderItem $line, bool $complimentary, User $user): Order
    {
        $this->ensureStatus($order, OrderStatus::Open);
        throw_if($line->order_id !== $order->id, BillingException::class, 'That item is not on this order.');

        $line->update(['is_complimentary' => $complimentary]);
        Audit::log($complimentary ? 'bill.item_complimentary' : 'bill.item_chargeable', $order, null, ['item' => $line->name]);

        return $this->recalculate($order);
    }

    /** Print the bill: sends any unsent items to the kitchen first, then assigns the bill number. */
    public function bill(Order $order, User $user): Order
    {
        $this->ensureRunning($order);

        if ($order->status === OrderStatus::Open) {
            if ($order->items()->whereNull('kot_id')->exists()) {
                $this->sendKot($order, $user);
            }

            if ($order->items()->get()->sum(fn ($l) => $l->activeQuantity()) <= 0) {
                throw new BillingException('Add items before printing the bill.');
            }

            DB::transaction(function () use ($order) {
                $this->recalculate($order);

                if ($order->bill_no === null) {
                    $outlet = $this->outlet();
                    $seq = $this->sequence->next("bill:{$outlet->id}:".Sequence::financialYear($order->business_date));
                    $order->bill_seq = $seq;
                    $order->bill_no = mb_substr(($outlet->setting('bill_prefix') ?? '').$seq, 0, 16);
                }

                $order->status = OrderStatus::Billed;
                $order->billed_at = now();
                $order->save();
            });
        }

        $this->spool->bill($order);

        return $order;
    }

    /**
     * Take payment. Bills first if needed. Cash may exceed the balance (change is given back).
     *
     * @param  list<array{method: string, amount: float, tendered?: ?float, reference?: ?string}>  $payments
     */
    public function settle(Order $order, array $payments, User $user): Order
    {
        $this->ensureRunning($order);

        if ($order->status === OrderStatus::Open) {
            $this->bill($order, $user);
        }

        $balance = (float) $order->balanceDue();
        $total = round(array_sum(array_map(fn ($p) => (float) $p['amount'], $payments)), 2);

        if ($total + 0.001 < $balance) {
            throw new BillingException('Payments ₹'.number_format($total, 2).' are less than the bill ₹'.number_format($balance, 2).'.');
        }
        if ($total - $balance > 0.001) {
            throw new BillingException('Payments are more than the bill. Enter the cash received as "tendered" to work out change.');
        }

        $methods = array_map(fn ($p) => PaymentMethod::from($p['method']), $payments);
        if (in_array(PaymentMethod::Due, $methods, true)) {
            throw_unless($user->can('billing.due'), BillingException::class, 'You are not allowed to settle bills as due.');
            throw_if(blank($order->customer_phone) || blank($order->customer_name), BillingException::class, 'Add the customer\'s name and phone number to settle as due.');
        }

        return DB::transaction(function () use ($order, $payments, $user) {
            foreach ($payments as $payment) {
                if ((float) $payment['amount'] <= 0) {
                    continue;
                }

                Payment::create([
                    'order_id' => $order->id,
                    'business_date' => $order->business_date,
                    'method' => $payment['method'],
                    'amount' => $payment['amount'],
                    'tendered' => $payment['tendered'] ?? null,
                    'reference' => $payment['reference'] ?? null,
                    'created_by' => $user->id,
                ]);
            }

            $order->update([
                'paid_total' => round((float) $order->payments()->sum('amount'), 2),
                'status' => OrderStatus::Settled,
                'settled_at' => now(),
            ]);

            return $order;
        });
    }

    /** Back from "bill printed" to "running", to add or cancel items. The bill number is kept. */
    public function reopen(Order $order, User $user, ?string $reason = null): Order
    {
        $this->ensureStatus($order, OrderStatus::Billed, 'Only a printed, unpaid bill can be reopened.');

        $order->update(['status' => OrderStatus::Open]);
        Audit::log('bill.reopened', $order, $reason, ['bill_no' => $order->bill_no]);

        return $order;
    }

    public function cancel(Order $order, string $reason, User $user): Order
    {
        $this->ensureRunning($order);

        DB::transaction(function () use ($order, $reason, $user) {
            $sent = $order->items()->whereNotNull('kot_id')->get()->filter(fn ($l) => $l->activeQuantity() > 0);

            foreach ($sent->groupBy(fn ($l) => $l->station_id ?? '') as $stationId => $lines) {
                $kot = Kot::create([
                    'order_id' => $order->id,
                    'kot_no' => $this->nextKotNo($order),
                    'type' => 'cancel',
                    'station_id' => $stationId ?: null,
                    'lines' => $lines->map(fn ($l) => $this->kotLine($l, $l->activeQuantity()))->values()->all(),
                    'reason' => $reason,
                    'created_by' => $user->id,
                ]);
                $this->spool->kot($kot);
            }

            $order->items()->whereNull('kot_id')->get()->each->forceDelete();
            $order->update([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancel_reason' => $reason,
            ]);

            Audit::log('bill.cancelled', $order, $reason, ['bill_no' => $order->bill_no, 'grand_total' => (float) $order->grand_total]);
        });

        return $order;
    }

    public function moveTable(Order $order, DiningTable $table, User $user): Order
    {
        $this->ensureRunning($order);
        throw_unless($order->order_type === OrderType::DineIn, BillingException::class, 'Only dine-in orders sit at a table.');
        throw_if($table->outlet_id !== $order->outlet_id, BillingException::class, 'That table is not in this outlet.');

        if (Order::forOutlet()->running()->where('table_id', $table->id)->exists()) {
            throw new BillingException("Table {$table->name} is occupied. Use merge instead.");
        }

        $from = $order->diningTable?->name;
        $order->update(['table_id' => $table->id, 'area_id' => $table->area_id]);
        Audit::log('table.moved', $order, null, ['from' => $from, 'to' => $table->name]);

        return $order;
    }

    /** Move every line of $source onto $target; $source is closed as merged. */
    public function merge(Order $target, Order $source, User $user): Order
    {
        $this->ensureStatus($target, OrderStatus::Open, 'Reopen the bill before merging into it.');
        $this->ensureStatus($source, OrderStatus::Open, 'Reopen the other bill before merging it.');
        throw_if($target->is($source), BillingException::class, 'Choose a different order to merge.');

        return DB::transaction(function () use ($target, $source, $user) {
            OrderItem::where('order_id', $source->id)->get()->each(fn ($line) => $line->update(['order_id' => $target->id]));
            Kot::where('order_id', $source->id)->get()->each(fn ($kot) => $kot->update(['order_id' => $target->id]));

            $source->update([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancel_reason' => "Merged into {$target->label()}",
            ]);
            $this->recalculate($source->refresh());
            Audit::log('table.merged', $target, null, ['from' => $source->label()]);

            return $this->recalculate($target);
        });
    }

    /** Recompute line and order totals from the stored lines. */
    public function recalculate(Order $order): Order
    {
        $lines = $order->items()->get();
        $active = $lines->filter(fn (OrderItem $l) => $l->activeQuantity() > 0)->values();

        $result = $this->calculator->calculate(
            $active->map(fn (OrderItem $l) => [
                'quantity' => $l->activeQuantity(),
                'unit_price' => (float) $l->unit_price,
                'discount_percent' => (float) $l->discount_percent,
                'is_complimentary' => $l->is_complimentary,
                'taxes' => $l->taxes ?? [],
            ])->all(),
            [
                'prices_include_tax' => $order->prices_include_tax,
                'discount_type' => $order->discount_type,
                'discount_value' => (float) $order->discount_value,
                'service_charge_percent' => (float) $order->service_charge_percent,
                'round_off' => $this->outlet()->setting('round_off'),
            ],
        );

        foreach ($active as $i => $line) {
            $line->fill($result['lines'][$i])->save();   // save() is a no-op when nothing changed
        }
        $lines->diff($active)->each(fn ($l) => $l->fill(['line_total' => 0, 'taxable_amount' => 0, 'tax_amount' => 0])->save());

        $order->fill([
            'sub_total' => $result['sub_total'],
            'discount_amount' => $result['discount_amount'],
            'service_charge_amount' => $result['service_charge_amount'],
            'tax_total' => $result['tax_total'],
            'tax_breakdown' => $result['tax_breakdown'],
            'round_off' => $result['round_off'],
            'grand_total' => $result['grand_total'],
        ])->save();

        return $order;
    }

    protected function kotLine(OrderItem $line, float $quantity): array
    {
        return [
            'order_item_id' => $line->id,
            'name' => $line->name,
            'quantity' => $quantity,
            'note' => $line->note,
            'addons' => array_column($line->addons ?? [], 'name'),
            'food_type' => $line->food_type,
        ];
    }

    protected function nextKotNo(Order $order): int
    {
        return $this->sequence->next("kot:{$order->outlet_id}:{$order->business_date->toDateString()}");
    }

    protected function outlet(): Outlet
    {
        return Outlet::findOrFail($this->context->outletId);
    }

    protected function ensureRunning(Order $order): void
    {
        if (! $order->status->isRunning()) {
            throw new BillingException("This order is already {$order->status->label()}.");
        }
    }

    protected function ensureStatus(Order $order, OrderStatus $status, ?string $message = null): void
    {
        $this->ensureRunning($order);

        if ($order->status !== $status) {
            throw new BillingException($message ?? "This order is {$order->status->label()}.");
        }
    }
}
