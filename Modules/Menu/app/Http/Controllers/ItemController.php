<?php

namespace Modules\Menu\Http\Controllers;

use App\Core\Enums\FoodType;
use App\Core\Enums\OrderType;
use App\Core\Validation\UniqueName;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Menu\Models\AddonGroup;
use Modules\Menu\Models\Category;
use Modules\Menu\Models\Item;
use Modules\Menu\Support\ItemSaver;
use Modules\Setup\Models\Area;
use Modules\Setup\Models\Station;
use Modules\Setup\Models\TaxGroup;

class ItemController extends Controller
{
    public function index(Request $request): View
    {
        $categories = Category::orderBy('sort_order')->orderBy('name')->get();
        $counts = Item::query()->selectRaw('category_id, count(*) as total')->groupBy('category_id')->pluck('total', 'category_id');

        $items = Item::with(['category', 'variations', 'taxGroup', 'station'])
            ->when($request->query('category'), fn ($q, $id) => $q->where('category_id', $id))
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")->orWhere('short_code', $term)))
            ->when($request->query('food_type'), fn ($q, $type) => $q->where('food_type', $type))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->query('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->orderBy('sort_order')->orderBy('name')
            ->paginate(50)->withQueryString();

        return view('menu::items.index', compact('categories', 'counts', 'items'));
    }

    public function create(Request $request): View
    {
        return $this->form(new Item([
            'category_id' => $request->query('category'),
            'food_type' => FoodType::Veg,
            'is_active' => true,
            'tax_group_id' => TaxGroup::orderBy('sort_order')->value('id'),
            'station_id' => Station::orderBy('sort_order')->value('id'),
        ]));
    }

    public function store(Request $request, ItemSaver $saver): RedirectResponse
    {
        $data = $this->validated($request);
        $data['sort_order'] = (Item::where('category_id', $data['category_id'])->max('sort_order') ?? 0) + 1;
        $item = $saver->save(new Item, $data);

        return $request->boolean('add_another')
            ? redirect()->route('menu.items.create', ['category' => $item->category_id])->with('success', "\"{$item->name}\" added.")
            : redirect()->route('menu.items.index', ['category' => $item->category_id])->with('success', "\"{$item->name}\" added.");
    }

    public function edit(Item $item): View
    {
        return $this->form($item->load(['variations', 'addonGroupLinks', 'prices']));
    }

    public function update(Request $request, Item $item, ItemSaver $saver): RedirectResponse
    {
        $saver->save($item, $this->validated($request, $item));

        return redirect()->route('menu.items.index', ['category' => $item->category_id])->with('success', "\"{$item->name}\" saved.");
    }

    public function destroy(Item $item): RedirectResponse
    {
        $item->delete();

        return back()->with('success', "\"{$item->name}\" deleted.");
    }

    /** Quick on/off from the list. */
    public function toggle(Item $item): RedirectResponse
    {
        $item->update(['is_active' => ! $item->is_active]);

        return back()->with('success', "\"{$item->name}\" ".($item->is_active ? 'is now active.' : 'is now hidden from billing.'));
    }

    protected function form(Item $item): View
    {
        $variationNames = $item->variations?->pluck('name', 'id') ?? collect();

        return view('menu::items.form', [
            'item' => $item,
            'categories' => Category::orderBy('sort_order')->orderBy('name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->name]),
            'taxGroups' => TaxGroup::orderBy('sort_order')->pluck('name', 'id'),
            'stations' => Station::orderBy('sort_order')->pluck('name', 'id'),
            'addonGroups' => AddonGroup::withCount('addons')->orderBy('sort_order')->orderBy('name')->get(),
            'areas' => Area::forOutlet()->orderBy('sort_order')->pluck('name', 'id'),
            'variationRows' => old('variations', $item->variations?->map->only('id', 'name', 'price')->values()->all() ?? []),
            'priceRows' => old('prices', $item->prices?->map(fn ($p) => [
                'variation' => $variationNames[$p->variation_id] ?? '',
                'area_id' => $p->area_id ?? '',
                'order_type' => $p->order_type ?? '',
                'price' => $p->price,
            ])->values()->all() ?? []),
            'selectedAddonGroups' => old('addon_group_ids', $item->addonGroupLinks?->pluck('addon_group_id')->all() ?? []),
        ]);
    }

    protected function validated(Request $request, ?Item $item = null): array
    {
        $tenantId = $request->user()->tenant_id;
        $exists = fn (string $table) => Rule::exists($table, 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category_id' => ['required', $exists('menu_categories')],
            'short_code' => ['nullable', 'string', 'max:20', (new UniqueName('menu_items', 'short_code'))->ignore($item?->id)],
            'online_name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'food_type' => ['required', Rule::enum(FoodType::class)],
            'price' => ['required_without:variations', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            'tax_group_id' => ['nullable', $exists('tax_groups')],
            'station_id' => ['nullable', $exists('stations')],
            'hsn_code' => ['nullable', 'string', 'max:10'],
            'is_active' => ['boolean'],
            'variations' => ['array'],
            'variations.*.id' => ['nullable', 'string'],
            'variations.*.name' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'variations.*.price' => ['required', 'numeric', 'min:0'],
            'addon_group_ids' => ['array'],
            'addon_group_ids.*' => [$exists('addon_groups')],
            'prices' => ['array'],
            'prices.*.variation' => ['nullable', 'string'],
            'prices.*.area_id' => ['nullable', $exists('areas')],
            'prices.*.order_type' => ['nullable', Rule::enum(OrderType::class)],
            'prices.*.price' => ['required', 'numeric', 'min:0'],
        ], [
            'price.required_without' => 'Enter a price, or add variations with their own prices.',
            'variations.*.name.distinct' => 'Variation names must be different.',

        ]);

        $data['variations'] = array_values($data['variations'] ?? []);
        $data['prices'] = array_values($data['prices'] ?? []);
        $data['addon_group_ids'] ??= [];
        // With variations, the item's own price is the lowest variation price (shown in lists and online menus).
        $data['price'] = $data['variations'] ? min(array_column($data['variations'], 'price')) : $data['price'];

        return $data;
    }
}
