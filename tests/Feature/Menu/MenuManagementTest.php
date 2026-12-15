<?php

use Modules\Menu\Models\Addon;
use Modules\Menu\Models\AddonGroup;
use Modules\Menu\Models\Category;
use Modules\Menu\Models\Item;
use Modules\Menu\Models\ItemPrice;
use Modules\Menu\Support\ItemSaver;
use Modules\Menu\Support\PriceResolver;
use Modules\Setup\Models\Area;
use Modules\Setup\Models\TaxGroup;

beforeEach(function () {
    [$this->tenant, $this->outlet, $this->user] = signInToOutlet();
    $this->category = Category::create(['name' => 'Starters']);
});

it('manages categories with one level of parents', function () {
    $this->post(route('menu.categories.store'), ['name' => 'Beverages'])->assertSessionHasNoErrors();
    $beverages = Category::where('name', 'Beverages')->sole();

    $this->post(route('menu.categories.store'), ['name' => 'Mocktails', 'parent_id' => $beverages->id])->assertSessionHasNoErrors();
    $mocktails = Category::where('name', 'Mocktails')->sole();
    expect($mocktails->parent_id)->toBe($beverages->id);

    // A sub-category cannot become a parent; a category cannot be its own parent.
    $this->post(route('menu.categories.store'), ['name' => 'Fruit', 'parent_id' => $mocktails->id])->assertSessionHasErrors('parent_id');
    $this->put(route('menu.categories.update', $beverages), ['name' => 'Beverages', 'parent_id' => $beverages->id])->assertSessionHasErrors('parent_id');

    $this->delete(route('menu.categories.destroy', $beverages))->assertSessionHas('error');
    $this->get(route('menu.categories.index'))->assertOk()->assertSee('Mocktails');
});

it('creates an item with variations, add-ons and special prices', function () {
    $area = Area::create(['name' => 'AC Hall']);
    $group = AddonGroup::create(['name' => 'Dips']);
    $gst5 = TaxGroup::where('name', 'GST 5%')->value('id');

    $this->get(route('menu.items.create'))->assertOk();

    $this->post(route('menu.items.store'), [
        'name' => 'Paneer Tikka', 'short_code' => 'PT', 'category_id' => $this->category->id, 'food_type' => 'veg',
        'tax_group_id' => $gst5, 'is_active' => 1,
        'variations' => [['id' => '', 'name' => 'Half', 'price' => '180'], ['id' => '', 'name' => 'Full', 'price' => '320']],
        'addon_group_ids' => [$group->id],
        'prices' => [['variation' => 'Full', 'area_id' => $area->id, 'order_type' => '', 'price' => '350']],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $item = Item::with(['variations', 'addonGroupLinks', 'prices'])->sole();
    expect($item->price)->toBe('180.00')                       // lowest variation
        ->and($item->variations->pluck('name')->all())->toBe(['Half', 'Full'])
        ->and($item->addonGroupLinks->pluck('addon_group_id')->all())->toBe([$group->id])
        ->and($item->prices->sole()->variation_id)->toBe($item->variations->firstWhere('name', 'Full')->id)
        ->and($item->prices->sole()->outlet_id)->toBe($this->outlet->id);

    $this->get(route('menu.items.index'))->assertOk()->assertSee('Paneer Tikka')->assertSee('Half ₹180');
});

it('keeps variation ids when editing and removes dropped variations', function () {
    $item = app(ItemSaver::class)->save(new Item, [
        'name' => 'Lassi', 'category_id' => $this->category->id, 'food_type' => 'veg', 'price' => 60,
        'variations' => [['name' => 'Regular', 'price' => 60], ['name' => 'Large', 'price' => 90]],
    ]);
    $regular = $item->variations->firstWhere('name', 'Regular');

    $this->put(route('menu.items.update', $item), [
        'name' => 'Sweet Lassi', 'category_id' => $this->category->id, 'food_type' => 'veg', 'is_active' => 1,
        'variations' => [['id' => $regular->id, 'name' => 'Regular', 'price' => '70']],
    ])->assertSessionHasNoErrors();

    $item->refresh()->load('variations');
    expect($item->name)->toBe('Sweet Lassi')
        ->and($item->variations->sole()->id)->toBe($regular->id)
        ->and($item->variations->sole()->price)->toBe('70.00')
        ->and($item->price)->toBe('70.00');
});

it('requires a price unless the item has variations, and unique short codes', function () {
    Item::create(['name' => 'Naan', 'short_code' => 'NAAN', 'category_id' => $this->category->id, 'price' => 40]);

    $this->post(route('menu.items.store'), ['name' => 'Roti', 'category_id' => $this->category->id, 'food_type' => 'veg'])
        ->assertSessionHasErrors('price');
    $this->post(route('menu.items.store'), ['name' => 'Butter Naan', 'short_code' => 'naan', 'price' => 50, 'category_id' => $this->category->id, 'food_type' => 'veg'])
        ->assertSessionHasErrors('short_code');
});

it('toggles and deletes items', function () {
    $item = Item::create(['name' => 'Naan', 'category_id' => $this->category->id, 'price' => 40]);

    $this->patch(route('menu.items.toggle', $item))->assertSessionHasNoErrors();
    expect($item->fresh()->is_active)->toBeFalse();

    $this->delete(route('menu.items.destroy', $item));
    expect(Item::count())->toBe(0)->and(Item::withTrashed()->count())->toBe(1);
});

it('manages add-on groups with their add-ons', function () {
    $this->post(route('menu.addon-groups.store'), [
        'name' => 'Extra Toppings', 'min_select' => 0, 'max_select' => 2,
        'addons' => [['name' => 'Cheese', 'price' => '30', 'food_type' => 'veg', 'is_active' => 1], ['name' => 'Chicken', 'price' => '60', 'food_type' => 'non_veg', 'is_active' => 1]],
    ])->assertRedirect(route('menu.addon-groups.index'));

    $group = AddonGroup::with('addons')->sole();
    expect($group->addons->pluck('name')->all())->toBe(['Cheese', 'Chicken'])->and($group->selectionHint())->toBe('Pick up to 2');

    $cheese = $group->addons->first();
    $this->put(route('menu.addon-groups.update', $group), [
        'name' => 'Extra Toppings', 'min_select' => 3, 'max_select' => 2,
        'addons' => [['id' => $cheese->id, 'name' => 'Cheese', 'price' => '35', 'food_type' => 'veg']],
    ])->assertSessionHasErrors('min_select');

    $this->put(route('menu.addon-groups.update', $group), [
        'name' => 'Extra Toppings', 'min_select' => 0, 'max_select' => 0,
        'addons' => [['id' => $cheese->id, 'name' => 'Cheese', 'price' => '35', 'food_type' => 'veg']],
    ])->assertSessionHasNoErrors();

    expect(Addon::pluck('name')->all())->toBe(['Cheese'])->and(Addon::sole()->id)->toBe($cheese->id);
    $this->get(route('menu.addon-groups.index'))->assertOk()->assertSee('Extra Toppings');
});

it('picks the most specific price', function () {
    $ac = Area::create(['name' => 'AC']);
    $item = Item::create(['name' => 'Biryani', 'category_id' => $this->category->id, 'price' => 250]);
    $p = fn (array $attrs) => ItemPrice::create(['item_id' => $item->id] + $attrs);

    $p(['order_type' => 'delivery', 'price' => 280]);
    $p(['area_id' => $ac->id, 'outlet_id' => $this->outlet->id, 'price' => 270]);
    $p(['area_id' => $ac->id, 'outlet_id' => $this->outlet->id, 'order_type' => 'dine_in', 'price' => 275]);

    $resolver = app(PriceResolver::class);
    $price = fn (?string $area, ?string $type) => $resolver->price($item->fresh(), null, $this->outlet->id, $area, $type);

    expect($price(null, 'pickup'))->toBe('250.00')
        ->and($price(null, 'delivery'))->toBe('280.00')
        ->and($price($ac->id, 'pickup'))->toBe('270.00')
        ->and($price($ac->id, 'dine_in'))->toBe('275.00');
});

it('lets captains see the menu but not change it', function () {
    $this->actingAs(makeUser($this->tenant, 'Captain'));

    $this->get(route('menu.items.index'))->assertOk()->assertDontSee(route('menu.items.create'));
    $this->get(route('menu.items.create'))->assertForbidden();
    $this->post(route('menu.categories.store'), ['name' => 'X'])->assertForbidden();
});
