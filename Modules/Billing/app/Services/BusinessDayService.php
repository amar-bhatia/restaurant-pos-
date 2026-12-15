<?php

namespace Modules\Billing\Services;

use App\Core\Models\Outlet;
use App\Core\Support\Audit;
use App\Core\Support\CurrentContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Enums\OrderStatus;
use Modules\Billing\Enums\PaymentMethod;
use Modules\Billing\Models\BusinessDay;
use Modules\Billing\Models\CashEntry;
use Modules\Billing\Models\Order;
use Modules\Billing\Models\Payment;

/**
 * The outlet's trading day. Opens automatically with the first order and stays open (even past midnight)
 * until someone runs the day end, so late-night bills belong to the evening they started in.
 */
class BusinessDayService
{
    public const DENOMINATIONS = [500, 200, 100, 50, 20, 10, 5, 2, 1];

    public function current(?User $user = null): BusinessDay
    {
        return $this->open() ?? BusinessDay::create([
            'business_date' => now($this->timezone())->toDateString(),
            'opened_at' => now(),
            'opened_by' => $user?->id,
            'opening_cash' => 0,
        ]);
    }

    public function open(): ?BusinessDay
    {
        return BusinessDay::forOutlet()->whereNull('closed_at')->latest('opened_at')->first();
    }

    /** Figures for the day-end screen and Z report. */
    public function summary(BusinessDay $day): array
    {
        $orders = Order::where('business_day_id', $day->id)->get();
        $settled = $orders->where('status', OrderStatus::Settled);
        $payments = Payment::whereIn('order_id', $settled->pluck('id'))->get();
        $cashEntries = CashEntry::where('business_day_id', $day->id)->get();

        $byMethod = collect(PaymentMethod::cases())
            ->mapWithKeys(fn ($m) => [$m->value => round((float) $payments->where('method', $m)->sum('amount'), 2)])
            ->filter()->all();

        $taxes = $settled->flatMap(fn ($o) => $o->tax_breakdown ?? [])
            ->groupBy(fn ($t) => $t['name'].' '.$t['rate'].'%')
            ->map(fn ($group) => round($group->sum('amount'), 2))->all();

        $cashSales = $byMethod[PaymentMethod::Cash->value] ?? 0;
        $cashIn = round((float) $cashEntries->where('type', 'in')->sum('amount'), 2);
        $cashOut = round((float) $cashEntries->whereIn('type', ['out', 'expense'])->sum('amount'), 2);

        return [
            'business_date' => $day->business_date->toDateString(),
            'orders' => $settled->count(),
            'cancelled_orders' => $orders->where('status', OrderStatus::Cancelled)->count(),
            'running_orders' => $orders->filter(fn ($o) => $o->status->isRunning())->count(),
            'gross_sales' => round((float) $settled->sum('sub_total'), 2),
            'discounts' => round((float) $settled->sum('discount_amount'), 2),
            'service_charge' => round((float) $settled->sum('service_charge_amount'), 2),
            'taxes' => $taxes,
            'tax_total' => round((float) $settled->sum('tax_total'), 2),
            'round_off' => round((float) $settled->sum('round_off'), 2),
            'net_sales' => round((float) $settled->sum('grand_total'), 2),
            'by_payment' => $byMethod,
            'by_order_type' => $settled->groupBy(fn ($o) => $o->order_type->label())->map(fn ($g) => ['orders' => $g->count(), 'amount' => round((float) $g->sum('grand_total'), 2)])->all(),
            'opening_cash' => (float) $day->opening_cash,
            'cash_sales' => $cashSales,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected_cash' => round((float) $day->opening_cash + $cashSales + $cashIn - $cashOut, 2),
        ];
    }

    /**
     * Close the day: freeze the figures, record the counted cash.
     *
     * @param  array<int|string, int>  $denominations  note value => count
     */
    public function close(BusinessDay $day, array $denominations, User $user, ?string $note = null): BusinessDay
    {
        if (! $day->isOpen()) {
            throw new BillingException('This day has already been closed.');
        }

        $running = Order::where('business_day_id', $day->id)->running()->count();
        if ($running > 0) {
            throw new BillingException("Settle or cancel the {$running} running order(s) before the day end.");
        }

        return DB::transaction(function () use ($day, $denominations, $user, $note) {
            $counted = round(collect($denominations)->sum(fn ($count, $value) => (int) $value * (int) $count), 2);
            $summary = $this->summary($day);
            $summary['counted_cash'] = $counted;
            $summary['cash_difference'] = round($counted - $summary['expected_cash'], 2);
            $summary['note'] = $note;

            $day->update([
                'closed_at' => now(),
                'closed_by' => $user->id,
                'expected_cash' => $summary['expected_cash'],
                'counted_cash' => $counted,
                'denominations' => array_filter($denominations, fn ($count) => (int) $count > 0),
                'summary' => $summary,
            ]);

            Audit::log('day.closed', $day, $note, ['net_sales' => $summary['net_sales'], 'cash_difference' => $summary['cash_difference']]);

            return $day;
        });
    }

    protected function timezone(): string
    {
        return Outlet::find(app(CurrentContext::class)->outletId)?->timezone ?? config('app.timezone');
    }
}
