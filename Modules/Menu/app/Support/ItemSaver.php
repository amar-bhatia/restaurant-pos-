<?php

namespace Modules\Menu\Support;

use Illuminate\Support\Facades\DB;
use Modules\Menu\Models\Item;
use Modules\Menu\Models\ItemAddonGroup;
use Modules\Menu\Models\ItemPrice;
use Modules\Menu\Models\ItemVariation;
use Modules\Setup\Models\Area;

/**
 * Saves an item with its variations, add-on groups and price overrides in one go.
 *
 * $data keys: item attributes, plus optional
 *  - variations:      [{id?, name, price}]  (rows missing from the list are removed)
 *  - addon_group_ids: [ulid…]
 *  - prices:          [{variation (name or ''), area_id?, order_type?, price}]
 * Child lists that are not present in $data are left untouched.
 */
class ItemSaver
{
    public const ITEM_FIELDS = ['category_id', 'name', 'short_code', 'online_name', 'description', 'food_type', 'price', 'tax_group_id', 'station_id', 'hsn_code', 'sort_order', 'is_active'];

    public function save(Item $item, array $data): Item
    {
        return DB::transaction(function () use ($item, $data) {
            $item->fill(array_intersect_key($data, array_flip(self::ITEM_FIELDS)));
            $item->save();

            if (array_key_exists('variations', $data)) {
                $this->syncVariations($item, $data['variations'] ?? []);
            }

            if (array_key_exists('addon_group_ids', $data)) {
                $this->syncAddonGroups($item, $data['addon_group_ids'] ?? []);
            }

            if (array_key_exists('prices', $data)) {
                $this->syncPrices($item, $data['prices'] ?? []);
            }

            return $item->fresh(['variations', 'addonGroupLinks', 'prices']);
        });
    }

    protected function syncVariations(Item $item, array $rows): void
    {
        $existing = $item->variations()->get()->keyBy('id');
        $byName = $existing->keyBy(fn ($v) => mb_strtolower($v->name));
        $kept = [];

        foreach (array_values($rows) as $i => $row) {
            // Match by id (form) or by name (import), so prices and history stay attached.
            $variation = $existing->get($row['id'] ?? '') ?? $byName->get(mb_strtolower(trim($row['name'])))
                ?? new ItemVariation(['item_id' => $item->id]);

            $variation->fill(['name' => trim($row['name']), 'price' => $row['price'], 'sort_order' => $i, 'is_active' => $row['is_active'] ?? true]);
            $variation->save();
            $kept[] = $variation->id;
        }

        $existing->except($kept)->each->delete();
    }

    protected function syncAddonGroups(Item $item, array $groupIds): void
    {
        $existing = $item->addonGroupLinks()->get()->keyBy('addon_group_id');
        $groupIds = array_values(array_unique(array_filter($groupIds)));

        foreach ($groupIds as $i => $groupId) {
            $link = $existing->get($groupId) ?? new ItemAddonGroup(['item_id' => $item->id, 'addon_group_id' => $groupId]);
            $link->sort_order = $i;
            $link->save();
        }

        $existing->except($groupIds)->each->delete();
    }

    protected function syncPrices(Item $item, array $rows): void
    {
        $variationIds = $item->variations()->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id]);
        $areaOutlets = Area::whereIn('id', array_filter(array_column($rows, 'area_id')))->pluck('outlet_id', 'id');

        $item->prices()->get()->each->delete();

        foreach ($rows as $row) {
            if (($row['price'] ?? '') === '' || (empty($row['area_id']) && empty($row['order_type']))) {
                continue; // an override needs a price and at least one condition
            }

            ItemPrice::create([
                'item_id' => $item->id,
                'variation_id' => filled($row['variation'] ?? null) ? $variationIds->get(mb_strtolower($row['variation'])) : null,
                'area_id' => $row['area_id'] ?: null,
                'outlet_id' => $row['area_id'] ? $areaOutlets->get($row['area_id']) : null,
                'order_type' => $row['order_type'] ?: null,
                'price' => $row['price'],
            ]);
        }
    }
}
