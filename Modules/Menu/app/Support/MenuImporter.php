<?php

namespace Modules\Menu\Support;

use App\Core\Enums\FoodType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Menu\Models\Category;
use Modules\Menu\Models\Item;
use Modules\Setup\Models\Station;
use Modules\Setup\Models\TaxGroup;

/**
 * Menu import from Excel / CSV: one row per item, or one row per variation (repeat the item name).
 *
 * Column names are matched loosely (see ALIASES) so exports from other POS systems work with
 * few or no edits. parse() → plan() is a dry run shown as a preview; commit() applies the plan.
 */
class MenuImporter
{
    public const COLUMNS = [
        'category' => 'Category',
        'parent_category' => 'Parent Category',
        'item_name' => 'Item Name',
        'short_code' => 'Short Code',
        'variation' => 'Variation',
        'price' => 'Price',
        'food_type' => 'Food Type',
        'tax' => 'Tax',
        'station' => 'Station',
        'description' => 'Description',
        'hsn_code' => 'HSN Code',
        'online_name' => 'Online Name',
        'active' => 'Active',
    ];

    /** Accepted header spellings (after slugging: "Item Name" → item_name). */
    public const ALIASES = [
        'category' => ['category', 'category_name', 'item_category', 'main_category', 'menu_category'],
        'parent_category' => ['parent_category', 'parent_category_name', 'category_group', 'group', 'group_name', 'parent'],
        'item_name' => ['item_name', 'name', 'item', 'item_title', 'product_name', 'dish_name'],
        'short_code' => ['short_code', 'shortcode', 'item_code', 'code', 'item_short_code', 'sap_code'],
        'variation' => ['variation', 'variation_name', 'variant', 'variant_name', 'size', 'quantity'],
        'price' => ['price', 'item_price', 'rate', 'sale_price', 'selling_price', 'base_price', 'mrp', 'variation_price'],
        'food_type' => ['food_type', 'dietary', 'veg_non_veg', 'veg_nonveg', 'vegnon_veg', 'item_type', 'attribute', 'item_attribute', 'type'],
        'tax' => ['tax', 'tax_group', 'taxes', 'tax_name', 'gst', 'gst_rate', 'gst_percent', 'tax_rate'],
        'station' => ['station', 'kitchen_station', 'kitchen', 'kot_station', 'kitchen_department'],
        'description' => ['description', 'item_description', 'desc', 'details'],
        'hsn_code' => ['hsn_code', 'hsn', 'sac', 'hsn_sac', 'hsnsac_code', 'hsn_sac_code'],
        'online_name' => ['online_name', 'online_display_name', 'display_name', 'online_item_name'],
        'active' => ['active', 'is_active', 'status', 'enabled', 'item_status'],
    ];

    protected ?Collection $taxGroups = null;

    public function __construct(protected ItemSaver $saver) {}

    /** @return array{rows: list<array>, errors: list<array{row:int, message:string}>, unmapped: list<string>} */
    public function parse(string $path, ?string $extension = null): array
    {
        $readerType = match (strtolower((string) $extension)) {
            'csv', 'txt' => \Maatwebsite\Excel\Excel::CSV,
            'xls' => \Maatwebsite\Excel\Excel::XLS,
            'xlsx' => \Maatwebsite\Excel\Excel::XLSX,
            default => null,
        };

        $sheet = Excel::toArray(new class implements ToArray, WithHeadingRow
        {
            public function array(array $array): void {}
        }, $path, null, $readerType)[0] ?? [];

        $headers = array_keys($sheet[0] ?? []);
        $map = $this->mapHeaders($headers);
        $rows = [];
        $errors = [];

        foreach ($sheet as $i => $raw) {
            $line = $i + 2; // heading is row 1
            $row = [];
            foreach ($map as $field => $header) {
                $row[$field] = is_string($raw[$header] ?? null) ? trim($raw[$header]) : ($raw[$header] ?? null);
            }

            if (collect($row)->filter(fn ($v) => $v !== null && $v !== '')->isEmpty()) {
                continue; // blank line
            }

            $price = $this->money($row['price'] ?? null);
            $problem = match (true) {
                blank($row['item_name'] ?? null) => 'Item name is missing.',
                blank($row['category'] ?? null) => 'Category is missing.',
                $price === null => 'Price "'.($row['price'] ?? '').'" is not a number.',
                default => null,
            };

            if ($problem) {
                $errors[] = ['row' => $line, 'message' => $problem];

                continue;
            }

            $rows[] = [
                'line' => $line,
                'category' => (string) $row['category'],
                'parent_category' => filled($row['parent_category'] ?? null) ? (string) $row['parent_category'] : null,
                'name' => (string) $row['item_name'],
                'short_code' => filled($row['short_code'] ?? null) ? (string) $row['short_code'] : null,
                'variation' => filled($row['variation'] ?? null) ? (string) $row['variation'] : null,
                'price' => $price,
                'food_type' => FoodType::parse($row['food_type'] ?? null)->value,
                'tax' => filled($row['tax'] ?? null) ? (string) $row['tax'] : null,
                'station' => filled($row['station'] ?? null) ? (string) $row['station'] : null,
                'description' => filled($row['description'] ?? null) ? (string) $row['description'] : null,
                'hsn_code' => filled($row['hsn_code'] ?? null) ? (string) $row['hsn_code'] : null,
                'online_name' => filled($row['online_name'] ?? null) ? (string) $row['online_name'] : null,
                'is_active' => $this->bool($row['active'] ?? null),
            ];
        }

        return [
            'rows' => $rows,
            'errors' => $errors,
            'unmapped' => array_values(array_diff(array_filter($headers, 'is_string'), $map)),
            'missing' => array_values(array_diff(['category', 'item_name', 'price'], array_keys($map))),
        ];
    }

    /**
     * Dry run: what would be created or updated.
     *
     * @return array{items: list<array>, new_categories: list<string>, new_stations: list<string>, new_tax_groups: list<string>, errors: list<array>}
     */
    public function plan(array $parsed): array
    {
        $categories = Category::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id]);
        $stations = Station::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id]);
        $existing = Item::with('category')->get();
        $byCode = $existing->whereNotNull('short_code')->keyBy(fn ($i) => mb_strtolower($i->short_code));
        $byName = $existing->keyBy(fn ($i) => mb_strtolower($i->category?->name.'|'.$i->name));

        $errors = $parsed['errors'];
        $items = [];
        $newTaxGroups = [];

        foreach (collect($parsed['rows'])->groupBy(fn ($r) => mb_strtolower($r['category'].'|'.$r['name'])) as $rows) {
            $first = $rows->first();
            $tax = $this->resolveTax($first['tax']);

            if ($tax === false) {
                $errors[] = ['row' => $first['line'], 'message' => "Tax \"{$first['tax']}\" is not a tax group name or a GST rate."];

                continue;
            }
            if (is_array($tax)) {
                $newTaxGroups[$tax['name']] = $tax;
            }

            $match = ($first['short_code'] ? $byCode->get(mb_strtolower($first['short_code'])) : null)
                ?? $byName->get(mb_strtolower($first['category'].'|'.$first['name']));

            $variations = $rows->whereNotNull('variation')
                ->map(fn ($r) => ['name' => $r['variation'], 'price' => $r['price']])
                ->unique(fn ($v) => mb_strtolower($v['name']))->values()->all();

            $items[] = [
                'id' => $match?->id,
                'action' => $match ? 'update' : 'create',
                'line' => $first['line'],
                'category' => $first['category'],
                'parent_category' => $first['parent_category'],
                'name' => $first['name'],
                'short_code' => $first['short_code'],
                'food_type' => $first['food_type'],
                'price' => $variations ? (string) min(array_column($variations, 'price')) : $first['price'],
                'variations' => $variations,
                'tax' => is_array($tax) ? ['new' => $tax['name']] : ['id' => $tax],
                'station' => $first['station'],
                'description' => $first['description'],
                'hsn_code' => $first['hsn_code'],
                'online_name' => $first['online_name'],
                'is_active' => $first['is_active'],
            ];
        }

        $wantedCategories = collect($items)->flatMap(fn ($i) => array_filter([$i['category'], $i['parent_category']]));

        return [
            'items' => $items,
            'new_categories' => $wantedCategories->unique(fn ($c) => mb_strtolower($c))->reject(fn ($c) => $categories->has(mb_strtolower($c)))->values()->all(),
            'new_stations' => collect($items)->pluck('station')->filter()->unique(fn ($s) => mb_strtolower($s))->reject(fn ($s) => $stations->has(mb_strtolower($s)))->values()->all(),
            'new_tax_groups' => array_values($newTaxGroups),
            'errors' => $errors,
        ];
    }

    /** Apply a plan from plan(). Returns [created, updated]. */
    public function commit(array $plan): array
    {
        return DB::transaction(function () use ($plan) {
            $taxGroups = [];
            foreach ($plan['new_tax_groups'] as $group) {
                $taxGroups[$group['name']] = TaxGroup::firstOrCreate(['name' => $group['name']], ['components' => $group['components']])->id;
            }

            $categoryId = $this->finder(Category::class, fn (string $name, ?string $parentId) => Category::create(['name' => $name, 'parent_id' => $parentId])->id);
            $stationId = $this->finder(Station::class, fn (string $name) => Station::create(['name' => $name])->id);
            [$created, $updated] = [0, 0];

            foreach ($plan['items'] as $i => $row) {
                $parentId = $row['parent_category'] ? $categoryId($row['parent_category'], null) : null;
                $item = $row['id'] ? Item::find($row['id']) : null;
                $item ? $updated++ : $created++;

                $this->saver->save($item ?? new Item, [
                    'category_id' => $categoryId($row['category'], $parentId),
                    'name' => $row['name'],
                    'short_code' => $row['short_code'],
                    'food_type' => $row['food_type'],
                    'price' => $row['price'],
                    'tax_group_id' => isset($row['tax']['new']) ? $taxGroups[$row['tax']['new']] : $row['tax']['id'],
                    'station_id' => $row['station'] ? $stationId($row['station']) : ($item?->station_id),
                    'description' => $row['description'] ?? $item?->description,
                    'hsn_code' => $row['hsn_code'] ?? $item?->hsn_code,
                    'online_name' => $row['online_name'] ?? $item?->online_name,
                    'is_active' => $row['is_active'],
                    'sort_order' => $item?->sort_order ?? $i,
                ] + ($row['variations'] || ! $item ? ['variations' => $row['variations']] : []));
            }

            return [$created, $updated];
        });
    }

    /** Find-or-create by case-insensitive name, memoised for the import run. */
    protected function finder(string $model, callable $create): callable
    {
        $known = $model::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id]);

        return function (string $name, ...$args) use (&$known, $create) {
            $key = mb_strtolower(trim($name));

            return $known[$key] ??= $create(trim($name), ...$args);
        };
    }

    protected function mapHeaders(array $headers): array
    {
        $map = [];
        foreach (self::ALIASES as $field => $aliases) {
            foreach ($aliases as $alias) {
                if (in_array($alias, $headers, true)) {
                    $map[$field] = $alias;

                    break;
                }
            }
        }

        return $map;
    }

    /** Tax group id; a definition for a new "GST x%" group; null for none; false if unknown. */
    protected function resolveTax(?string $value): string|array|null|false
    {
        if ($value === null) {
            return null;
        }

        $groups = $this->taxGroups ??= TaxGroup::all();

        if ($group = $groups->first(fn ($g) => mb_strtolower($g->name) === mb_strtolower($value))) {
            return $group->id;
        }

        if (! preg_match('/^\D*?(\d+(?:\.\d+)?)\s*%?\s*$/', $value, $m)) {
            return in_array(mb_strtolower($value), ['no tax', 'none', 'nil', 'exempt', '-'], true) ? null : false;
        }

        $rate = (float) $m[1];
        if ($rate == 0) {
            return null;
        }
        if ($group = $groups->first(fn ($g) => abs($g->totalRate() - $rate) < 0.001)) {
            return $group->id;
        }

        $half = $rate / 2;
        $label = rtrim(rtrim(number_format($rate, 2), '0'), '.');

        return ['name' => "GST {$label}%", 'components' => [['name' => 'CGST', 'rate' => $half], ['name' => 'SGST', 'rate' => $half]]];
    }

    protected function money(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return number_format((float) $value, 2, '.', '');
        }

        $clean = preg_replace('/[^\d.\-]/', '', Str::of((string) $value)->replace(['₹', 'Rs.', 'Rs', 'INR', ','], '')->toString());

        return is_numeric($clean) && (float) $clean >= 0 ? number_format((float) $clean, 2, '.', '') : null;
    }

    protected function bool(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return ! in_array(mb_strtolower(trim((string) $value)), ['0', 'no', 'n', 'false', 'inactive', 'disabled', 'off', 'hidden'], true);
    }

    /** Rows for export / the template: same columns as the importer reads. */
    public function exportRows(): Collection
    {
        $items = Item::with(['category.parent', 'variations', 'taxGroup', 'station'])->orderBy('category_id')->orderBy('sort_order')->get();

        return $items->flatMap(function (Item $item) {
            $base = [
                $item->category?->name, $item->category?->parent?->name, $item->name, $item->short_code,
            ];
            $tail = [
                $item->food_type->label(), $item->taxGroup?->name, $item->station?->name, $item->description,
                $item->hsn_code, $item->online_name, $item->is_active ? 'Yes' : 'No',
            ];

            if ($item->variations->isEmpty()) {
                return [[...$base, null, (float) $item->price, ...$tail]];
            }

            return $item->variations->map(fn ($v) => [...$base, $v->name, (float) $v->price, ...$tail])->all();
        });
    }
}
