<?php

namespace Modules\Billing\Services;

use Illuminate\Support\Collection;
use Modules\Billing\Models\ItemOutletStatus;
use Modules\Menu\Models\Item;
use Modules\Menu\Support\PriceResolver;

/**
 * Turns what the billing screen sends (item id, variation, add-ons, quantity) into a priced order line,
 * using the menu on the server. Shared by saving lines and by live quotes, so both always agree.
 */
class LineBuilder
{
    public function __construct(protected PriceResolver $prices) {}

    /**
     * @param  list<array{item_id: string, variation_id?: ?string, quantity: float|string, addon_ids?: list<string>, note?: ?string}>  $lines
     * @return list<array> order_items attributes (without order_id / created_by)
     */
    public function build(array $lines, string $outletId, ?string $areaId, string $orderType): array
    {
        if ($lines === []) {
            return [];
        }

        $items = Item::with(['variations', 'prices', 'taxGroup', 'addonGroupLinks.addonGroup.addons'])
            ->whereIn('id', array_column($lines, 'item_id'))->get()->keyBy('id');
        $outOfStock = ItemOutletStatus::forOutlet($outletId)->where('out_of_stock', true)->pluck('item_id')->flip();

        return array_map(fn ($line) => $this->line($line, $items, $outOfStock, $outletId, $areaId, $orderType), $lines);
    }

    protected function line(array $line, Collection $items, Collection $outOfStock, string $outletId, ?string $areaId, string $orderType): array
    {
        $item = $items->get($line['item_id']);

        if (! $item || ! $item->is_active) {
            throw new BillingException('An item in this order is no longer on the menu.');
        }
        if ($outOfStock->has($item->id)) {
            throw new BillingException("{$item->name} is out of stock.");
        }
        if ((float) $line['quantity'] <= 0) {
            throw new BillingException("Quantity of {$item->name} must be more than zero.");
        }

        $variation = null;
        if ($item->variations->isNotEmpty()) {
            $variation = $item->variations->firstWhere('id', $line['variation_id'] ?? null)
                ?? throw new BillingException("Choose a variation for {$item->name}.");
        }

        $allowed = $item->addonGroupLinks
            ->flatMap(fn ($link) => $link->addonGroup?->addons ?? collect())
            ->where('is_active', true)->keyBy('id');
        $addons = collect($line['addon_ids'] ?? [])->unique()->map(fn ($id) => $allowed->get($id)
            ?? throw new BillingException("That add-on is not available for {$item->name}."));

        $price = (float) $this->prices->price($item, $variation?->id, $outletId, $areaId, $orderType);

        return [
            'item_id' => $item->id,
            'variation_id' => $variation?->id,
            'name' => $variation ? "{$item->name} ({$variation->name})" : $item->name,
            'food_type' => $item->food_type->value,
            'quantity' => round((float) $line['quantity'], 3),
            'unit_price' => round($price + $addons->sum(fn ($a) => (float) $a->price), 2),
            'addons' => $addons->isEmpty() ? null : $addons->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'price' => (float) $a->price])->values()->all(),
            'note' => filled($line['note'] ?? null) ? mb_substr(trim($line['note']), 0, 255) : null,
            'station_id' => $item->station_id,
            'tax_group_id' => $item->tax_group_id,
            'taxes' => $item->taxGroup?->components ?? [],
        ];
    }
}
