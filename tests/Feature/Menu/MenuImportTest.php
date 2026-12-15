<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Menu\Models\Category;
use Modules\Menu\Models\Item;
use Modules\Menu\Support\MenuExport;
use Modules\Menu\Support\MenuImporter;
use Modules\Setup\Models\Station;

beforeEach(function () {
    Storage::fake();
    [$this->tenant, $this->outlet, $this->user] = signInToOutlet();
});

function csvFile(array $rows, string $name = 'menu.csv'): UploadedFile
{
    $out = fopen('php://temp', 'r+');
    foreach ($rows as $row) {
        fputcsv($out, $row, escape: '\\');
    }
    rewind($out);

    return UploadedFile::fake()->createWithContent($name, stream_get_contents($out));
}

/** Upload, check the preview, confirm. */
function importMenu(array $rows): TestResponse
{
    $preview = test()->post(route('menu.import.preview'), ['file' => csvFile($rows)])->assertOk();
    $token = $preview->viewData('token');

    return test()->post(route('menu.import.commit'), ['token' => $token]);
}

it('imports categories, items, variations, stations and taxes from our template columns', function () {
    importMenu([
        ['Category', 'Parent Category', 'Item Name', 'Short Code', 'Variation', 'Price', 'Food Type', 'Tax', 'Station', 'Description', 'HSN Code', 'Online Name', 'Active'],
        ['Starters', '', 'Paneer Tikka', 'PT', 'Half', '180', 'Veg', 'GST 5%', 'Kitchen', 'Grilled', '996331', '', 'Yes'],
        ['Starters', '', 'Paneer Tikka', 'PT', 'Full', '320', 'Veg', 'GST 5%', 'Kitchen', 'Grilled', '996331', '', 'Yes'],
        ['Main Course', '', 'Butter Chicken', 'BC', '', '₹ 1,380.00', 'Non Veg', '5', 'Kitchen', '', '', '', 'Yes'],
        ['Mocktails', 'Beverages', 'Virgin Mojito', 'VM', '', '160', 'veg', '12%', 'Bar Counter', '', '', '', 'No'],
    ])->assertRedirect(route('menu.items.index'))->assertSessionHas('success', 'Menu imported: 3 items added, 0 updated.');

    $tikka = Item::with('variations')->where('name', 'Paneer Tikka')->sole();
    expect($tikka->variations->pluck('price', 'name')->all())->toBe(['Half' => '180.00', 'Full' => '320.00'])
        ->and($tikka->price)->toBe('180.00')
        ->and($tikka->hsn_code)->toBe('996331');

    $chicken = Item::where('name', 'Butter Chicken')->sole();
    expect($chicken->price)->toBe('1380.00')
        ->and($chicken->food_type->value)->toBe('non_veg')
        ->and($chicken->taxGroup->name)->toBe('GST 5%');      // rate "5" matched the existing group

    $mojito = Item::where('name', 'Virgin Mojito')->sole();
    expect($mojito->is_active)->toBeFalse()
        ->and($mojito->category->parent->name)->toBe('Beverages')
        ->and($mojito->taxGroup->name)->toBe('GST 12%')       // created: CGST 6 + SGST 6
        ->and($mojito->taxGroup->totalRate())->toBe(12.0)
        ->and($mojito->station->name)->toBe('Bar Counter');

    expect(Station::count())->toBe(3);                         // Kitchen, Bar + new Bar Counter
});

it('recognises column names used by other POS exports', function () {
    importMenu([
        ['Item Category', 'Name', 'Item Code', 'Rate', 'Veg/Non Veg', 'GST', 'Some Other Column'],
        ['Breads', 'Garlic Naan', 'GN', '70', 'Veg', '5', 'ignored'],
        ['Breads', 'Egg Paratha', 'EP', '90', 'Egg', '5', 'ignored'],
    ])->assertSessionHasNoErrors();

    expect(Item::where('short_code', 'EP')->sole()->food_type->value)->toBe('egg')
        ->and(Category::sole()->name)->toBe('Breads');
});

it('updates existing items on re-import instead of duplicating them', function () {
    $header = ['Category', 'Item Name', 'Short Code', 'Variation', 'Price'];
    importMenu([$header, ['Starters', 'Paneer Tikka', 'PT', 'Half', '180'], ['Starters', 'Paneer Tikka', 'PT', 'Full', '320']]);
    $halfId = Item::sole()->variations()->where('name', 'Half')->value('id');

    importMenu([$header, ['Starters', 'Paneer Tikka Dry', 'PT', 'Half', '200'], ['Starters', 'Paneer Tikka Dry', 'PT', 'Full', '360']])
        ->assertSessionHas('success', 'Menu imported: 0 items added, 1 updated.');

    $item = Item::with('variations')->sole();
    expect($item->name)->toBe('Paneer Tikka Dry')
        ->and($item->variations->firstWhere('name', 'Half')->id)->toBe($halfId)
        ->and($item->variations->firstWhere('name', 'Half')->price)->toBe('200.00');
});

it('previews problems without saving anything', function () {
    $response = $this->post(route('menu.import.preview'), ['file' => csvFile([
        ['Category', 'Item Name', 'Price', 'Tax'],
        ['Starters', '', '100', ''],
        ['Starters', 'Soup', 'abc', ''],
        ['Starters', 'Salad', '120', 'Luxury tax'],
        ['Starters', 'Spring Roll', '150', ''],
    ])])->assertOk();

    $plan = $response->viewData('plan');
    expect(collect($plan['errors'])->pluck('row')->all())->toBe([2, 3, 4])
        ->and($plan['items'])->toHaveCount(1)
        ->and(Item::count())->toBe(0);

    $response->assertSee('Row 3: Price "abc" is not a number.');
});

it('explains when required columns are missing', function () {
    $this->post(route('menu.import.preview'), ['file' => csvFile([['Dish', 'Cost'], ['Soup', '100']])])
        ->assertRedirect()
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'Category, Item Name, Price'));
});

it('exports the menu in the same layout it imports', function () {
    importMenu([
        ['Category', 'Item Name', 'Short Code', 'Variation', 'Price', 'Food Type', 'Tax'],
        ['Starters', 'Paneer Tikka', 'PT', 'Half', '180', 'Veg', 'GST 5%'],
        ['Starters', 'Paneer Tikka', 'PT', 'Full', '320', 'Veg', 'GST 5%'],
    ]);

    $this->get(route('menu.export'))->assertOk()->assertDownload('menu-'.now()->format('Y-m-d').'.xlsx');
    $this->get(route('menu.import.template'))->assertOk()->assertDownload('menu-import-template.xlsx');

    $rows = app(MenuImporter::class)->exportRows();
    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toBe(['Starters', null, 'Paneer Tikka', 'PT', 'Half', 180.0, 'Veg', 'GST 5%', null, null, null, null, 'Yes']);
});

it('only accepts confirmations for its own restaurant\'s previews', function () {
    $this->post(route('menu.import.commit'), ['token' => (string) str()->ulid()])
        ->assertRedirect(route('menu.import.show'))
        ->assertSessionHas('error');
});

it('reads real Excel files too', function () {
    $this->get(route('menu.import.template'));
    $path = tempnam(sys_get_temp_dir(), 'menu').'.xlsx';
    Excel::store(new MenuExport(collect([
        ['Soups', null, 'Tomato Soup', 'TS', null, 110, 'Veg', 'GST 5%', 'Kitchen', null, null, null, 'Yes'],
    ])), basename($path), 'local');

    $file = new UploadedFile(Storage::disk('local')->path(basename($path)), 'menu.xlsx', null, null, true);
    $plan = $this->post(route('menu.import.preview'), ['file' => $file])->assertOk()->viewData('plan');

    expect($plan['items'][0]['name'])->toBe('Tomato Soup')->and($plan['items'][0]['price'])->toBe('110.00');
});
