<?php

namespace Modules\Billing\Services;

use App\Core\Models\Outlet;
use Modules\Billing\Models\Order;
use Modules\Billing\Models\OrderItem;

/**
 * Live totals for the billing screen while items are being added, before anything is saved.
 * Uses the same LineBuilder and BillCalculator as real orders, so the preview always matches the bill.
 */
class QuoteService
{
    public function __construct(protected LineBuilder $lines, protected BillCalculator $calculator) {}

    /**
     * @param  array{order_type: string, area_id?: ?string, lines: list<array>, discount?: ?array}  $data
     */
    public function quote(Outlet $outlet, ?Order $order, array $data): array
    {
        $orderType = $order?->order_type->value ?? $data['order_type'];
        $areaId = $order?->area_id ?? ($data['area_id'] ?? null);
        $new = $this->lines->build($data['lines'] ?? [], $outlet->id, $areaId, $orderType);

        $existing = $order
            ? $order->items()->get()->filter(fn (OrderItem $l) => $l->activeQuantity() > 0)->map(fn (OrderItem $l) => [
                'quantity' => $l->activeQuantity(),
                'unit_price' => (float) $l->unit_price,
                'discount_percent' => (float) $l->discount_percent,
                'is_complimentary' => $l->is_complimentary,
                'taxes' => $l->taxes ?? [],
            ])->values()->all()
            : [];

        $chargeService = in_array($orderType, $outlet->setting('service_charge_order_types') ?? [], true);

        $result = $this->calculator->calculate([...$existing, ...$new], [
            'prices_include_tax' => $order?->prices_include_tax ?? (bool) $outlet->setting('prices_include_tax'),
            'discount_type' => $order ? $order->discount_type : ($data['discount']['type'] ?? null),
            'discount_value' => $order ? (float) $order->discount_value : (float) ($data['discount']['value'] ?? 0),
            'service_charge_percent' => $order ? (float) $order->service_charge_percent : ($chargeService ? (float) $outlet->setting('service_charge_percent') : 0),
            'round_off' => $outlet->setting('round_off'),
        ]);

        unset($result['lines']);
        $result['paid_total'] = (float) ($order?->paid_total ?? 0);
        $result['balance'] = round(max(0, $result['grand_total'] - $result['paid_total']), 2);
        $result['new_line_prices'] = array_map(fn ($l) => $l['unit_price'], $new);

        return $result;
    }
}
