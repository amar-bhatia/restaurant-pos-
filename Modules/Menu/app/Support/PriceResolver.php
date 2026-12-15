<?php

namespace Modules\Menu\Support;

use Modules\Menu\Models\Item;
use Modules\Menu\Models\ItemPrice;

/**
 * Price of an item (or one of its variations) in a given outlet, area and order type.
 *
 * Overrides in item_prices match when each of their outlet / area / order type is either null (any)
 * or equal to the context. The most specific match wins; otherwise the variation's or item's own price.
 */
class PriceResolver
{
    public function price(Item $item, ?string $variationId = null, ?string $outletId = null, ?string $areaId = null, ?string $orderType = null): string
    {
        $prices = $item->relationLoaded('prices') ? $item->prices : $item->prices()->get();

        $match = $prices
            ->filter(fn (ItemPrice $p) => $p->variation_id === $variationId
                && in_array($p->outlet_id, [null, $outletId], true)
                && in_array($p->area_id, [null, $areaId], true)
                && in_array($p->order_type, [null, $orderType], true))
            ->sortByDesc(fn (ItemPrice $p) => ($p->area_id ? 4 : 0) + ($p->order_type ? 2 : 0) + ($p->outlet_id ? 1 : 0))
            ->first();

        if ($match) {
            return $match->price;
        }

        if ($variationId) {
            $variation = $item->variations->firstWhere('id', $variationId);

            return $variation?->price ?? $item->price;
        }

        return $item->price;
    }
}
