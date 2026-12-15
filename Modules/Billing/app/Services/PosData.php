<?php

namespace Modules\Billing\Services;

use App\Core\Enums\OrderType;
use App\Core\Models\Outlet;
use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Billing\Enums\OrderStatus;
use Modules\Billing\Enums\PaymentMethod;
use Modules\Billing\Models\ItemOutletStatus;
use Modules\Billing\Models\Order;
use Modules\Billing\Models\OrderItem;
use Modules\Menu\Models\AddonGroup;
use Modules\Menu\Models\Category;
use Modules\Menu\Models\Item;
use Modules\Setup\Models\Area;

/** JSON shapes the billing screen works with. */
class PosData
{
    /** Menu for the billing screen: loaded once, then searched and filtered in the browser. */
    public function catalog(Outlet $outlet): array
    {
        $outOfStock = ItemOutletStatus::forOutlet($outlet->id)->where('out_of_stock', true)->pluck('item_id')->flip();
        $categories = Category::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'parent_id']);
        $activeCategories = $categories->pluck('id')->flip();

        $items = Item::with(['variations' => fn ($q) => $q->where('is_active', true), 'prices', 'addonGroupLinks', 'taxGroup'])
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')
            ->get()
            ->filter(fn (Item $i) => $activeCategories->has($i->category_id))
            ->map(fn (Item $i) => [
                'id' => $i->id,
                'category_id' => $i->category_id,
                'name' => $i->name,
                'short_code' => $i->short_code,
                'food_type' => $i->food_type->value,
                'price' => (float) $i->price,
                'tax_rate' => $i->taxGroup?->totalRate() ?? 0,
                'variations' => $i->variations->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'price' => (float) $v->price])->values(),
                'addon_group_ids' => $i->addonGroupLinks->pluck('addon_group_id')->values(),
                // Overrides that can apply at this outlet; the screen picks the most specific one (same rule as PriceResolver).
                'prices' => $i->prices->filter(fn ($p) => $p->outlet_id === null || $p->outlet_id === $outlet->id)
                    ->map(fn ($p) => ['variation_id' => $p->variation_id, 'area_id' => $p->area_id, 'order_type' => $p->order_type, 'price' => (float) $p->price])->values(),
                'out_of_stock' => $outOfStock->has($i->id),
            ])->values();

        $addonGroups = AddonGroup::with(['addons' => fn ($q) => $q->where('is_active', true)])->get()
            ->map(fn ($g) => [
                'id' => $g->id, 'name' => $g->name, 'min' => $g->min_select, 'max' => $g->max_select,
                'addons' => $g->addons->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'price' => (float) $a->price, 'food_type' => $a->food_type->value])->values(),
            ])->keyBy('id');

        return ['categories' => $categories, 'items' => $items, 'addon_groups' => $addonGroups];
    }

    /** Areas with their tables and what is happening at each. */
    public function floor(Outlet $outlet): array
    {
        $running = Order::forOutlet($outlet->id)->running()->get()->keyBy('table_id');

        $areas = Area::forOutlet($outlet->id)->where('is_active', true)->with(['tables' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (Area $area) => [
                'id' => $area->id,
                'name' => $area->name,
                'tables' => $area->tables->map(function ($table) use ($running) {
                    $order = $running->get($table->id);

                    return [
                        'id' => $table->id,
                        'name' => $table->name,
                        'capacity' => $table->capacity,
                        'status' => $order ? $order->status->value : 'vacant',
                        'order_id' => $order?->id,
                        'amount' => $order ? (float) $order->grand_total : null,
                        'since' => $order?->created_at?->toIso8601String(),
                        'pax' => $order?->pax,
                    ];
                })->values(),
            ]);

        $others = Order::forOutlet($outlet->id)->running()->whereNull('table_id')->orderBy('order_no')->get()
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'order_no' => $o->order_no,
                'order_type' => $o->order_type->value,
                'label' => $o->label(),
                'status' => $o->status->value,
                'customer' => trim(($o->customer_name ?? '').' '.($o->customer_phone ?? '')),
                'amount' => (float) $o->grand_total,
                'since' => $o->created_at?->toIso8601String(),
            ])->values();

        return ['areas' => $areas, 'orders' => $others];
    }

    public function order(Order $order): array
    {
        $order->loadMissing(['items', 'diningTable', 'kots.station', 'payments']);

        return [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'bill_no' => $order->bill_no,
            'label' => $order->label(),
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'order_type' => $order->order_type->value,
            'table_id' => $order->table_id,
            'area_id' => $order->area_id,
            'pax' => $order->pax,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'customer_address' => $order->customer_address,
            'notes' => $order->notes,
            'discount' => ['type' => $order->discount_type, 'value' => (float) $order->discount_value, 'reason' => $order->discount_reason],
            'totals' => $this->totals($order),
            'lines' => $order->items->map(fn (OrderItem $l) => [
                'id' => $l->id,
                'item_id' => $l->item_id,
                'variation_id' => $l->variation_id,
                'name' => $l->name,
                'food_type' => $l->food_type,
                'quantity' => (float) $l->quantity,
                'cancelled_quantity' => (float) $l->cancelled_quantity,
                'active_quantity' => $l->activeQuantity(),
                'unit_price' => (float) $l->unit_price,
                'line_total' => (float) $l->line_total,
                'addons' => $l->addons ?? [],
                'note' => $l->note,
                'is_complimentary' => $l->is_complimentary,
                'sent' => $l->isSent(),
            ])->values(),
            'kots' => $order->kots->map(fn ($k) => ['kot_no' => $k->kot_no, 'type' => $k->type, 'station' => $k->station?->name, 'printed' => $k->printed_at !== null])->values(),
            'payments' => $order->payments->map(fn ($p) => ['method' => $p->method->label(), 'amount' => (float) $p->amount])->values(),
            'is_running' => $order->status->isRunning(),
        ];
    }

    public function totals(Order $order): array
    {
        return [
            'sub_total' => (float) $order->sub_total,
            'discount_amount' => (float) $order->discount_amount,
            'service_charge_percent' => (float) $order->service_charge_percent,
            'service_charge_amount' => (float) $order->service_charge_amount,
            'tax_breakdown' => $order->tax_breakdown ?? [],
            'tax_total' => (float) $order->tax_total,
            'round_off' => (float) $order->round_off,
            'grand_total' => (float) $order->grand_total,
            'paid_total' => (float) $order->paid_total,
            'balance' => (float) $order->balanceDue(),
        ];
    }

    /** Outlet settings and the signed-in user's rights, for the screen. */
    public function config(Outlet $outlet, User $user): array
    {
        return [
            'outlet' => ['id' => $outlet->id, 'name' => $outlet->name],
            'order_types' => OrderType::options(),
            'default_order_type' => $outlet->setting('default_order_type'),
            'prices_include_tax' => (bool) $outlet->setting('prices_include_tax'),
            'max_discount_percent' => (float) $outlet->setting('max_discount_percent'),
            'payment_methods' => PaymentMethod::options(),
            'can' => collect([
                'billing.settle', 'billing.discount', 'billing.discount_unlimited', 'billing.complimentary', 'billing.cancel',
                'billing.reprint', 'billing.modify_printed', 'billing.due', 'kot.create', 'kot.cancel', 'tables.manage', 'menu.availability',
            ])->mapWithKeys(fn ($p) => [$p => $user->can($p)]),
        ];
    }

    /** @return Collection<int, Order> */
    public function todaysOrders(string $businessDayId): Collection
    {
        return Order::where('business_day_id', $businessDayId)->with(['diningTable', 'payments'])->orderByDesc('order_no')->get();
    }

    public static function statusOptions(): array
    {
        return collect(OrderStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all();
    }
}
