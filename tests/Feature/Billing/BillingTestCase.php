<?php

use Illuminate\Testing\TestResponse;
use Modules\Billing\Printing\Document;
use Modules\Billing\Printing\EscposRenderer;
use Modules\Menu\Models\AddonGroup;
use Modules\Menu\Models\Category;
use Modules\Menu\Models\Item;
use Modules\Menu\Models\ItemPrice;
use Modules\Menu\Support\ItemSaver;
use Modules\Setup\Models\Area;
use Modules\Setup\Models\DiningTable;
use Modules\Setup\Models\Printer;
use Modules\Setup\Models\Station;
use Modules\Setup\Models\TaxGroup;

/**
 * A small restaurant: two areas, a few tables, a menu across two stations, and three printers.
 * Returns everything keyed by a short name.
 */
function billingFixture(): array
{
    $gst5 = TaxGroup::where('name', 'GST 5%')->value('id');
    $kitchen = Station::where('name', 'Kitchen')->value('id');
    $bar = Station::where('name', 'Bar')->value('id');

    $main = Area::create(['name' => 'Main Hall']);
    $ac = Area::create(['name' => 'AC Hall']);
    $t1 = DiningTable::create(['area_id' => $main->id, 'name' => 'T1', 'capacity' => 4]);
    $t2 = DiningTable::create(['area_id' => $main->id, 'name' => 'T2', 'capacity' => 4]);
    $ac1 = DiningTable::create(['area_id' => $ac->id, 'name' => 'A1', 'capacity' => 2]);

    $starters = Category::create(['name' => 'Starters']);
    $drinks = Category::create(['name' => 'Drinks']);
    $saver = app(ItemSaver::class);

    $tikka = $saver->save(new Item, ['name' => 'Paneer Tikka', 'short_code' => 'PT', 'category_id' => $starters->id, 'food_type' => 'veg',
        'price' => 180, 'tax_group_id' => $gst5, 'station_id' => $kitchen,
        'variations' => [['name' => 'Half', 'price' => 180], ['name' => 'Full', 'price' => 320]]]);
    $dips = AddonGroup::create(['name' => 'Dips', 'max_select' => 2]);
    $mint = $dips->addons()->create(['name' => 'Mint Chutney', 'price' => 20, 'food_type' => 'veg']);
    $saver->save($tikka, ['addon_group_ids' => [$dips->id]]);

    $naan = Item::create(['name' => 'Butter Naan', 'short_code' => 'BN', 'category_id' => $starters->id, 'price' => 50, 'tax_group_id' => $gst5, 'station_id' => $kitchen]);
    $coffee = Item::create(['name' => 'Cold Coffee', 'short_code' => 'CC', 'category_id' => $drinks->id, 'price' => 150, 'tax_group_id' => $gst5, 'station_id' => $bar]);
    ItemPrice::create(['item_id' => $coffee->id, 'area_id' => $ac->id, 'outlet_id' => $ac->outlet_id, 'price' => 170]);

    $kitchenPrinter = Printer::create(['name' => 'Kitchen', 'connection' => 'network', 'address' => '192.168.1.51', 'paper_width' => 80, 'station_ids' => [$kitchen]]);
    $barPrinter = Printer::create(['name' => 'Bar', 'connection' => 'network', 'address' => '192.168.1.52', 'paper_width' => 58, 'station_ids' => [$bar]]);
    $counter = Printer::create(['name' => 'Counter', 'connection' => 'network', 'address' => '192.168.1.50', 'paper_width' => 80, 'prints_bills' => true]);

    return compact('main', 'ac', 't1', 't2', 'ac1', 'tikka', 'mint', 'naan', 'coffee', 'kitchen', 'bar', 'kitchenPrinter', 'barPrinter', 'counter') + [
        'half' => $tikka->variations->firstWhere('name', 'Half'),
        'full' => $tikka->variations->firstWhere('name', 'Full'),
    ];
}

/** POST a new order from the billing screen. */
function placeOrder(array $payload): TestResponse
{
    return test()->postJson(route('pos.orders.store'), $payload + ['order_type' => 'dine_in', 'action' => 'kot']);
}

function line(Item $item, float $quantity = 1, array $extra = []): array
{
    return ['item_id' => $item->id, 'quantity' => $quantity] + $extra;
}

/**
 * Replace the thermal printer driver with a recorder. Printers named in $offline throw, like a
 * switched-off printer would. Returns the recorder: ->jobs is a list of ['printer' => id, 'text' => ticket].
 */
function fakePrinting(array $offline = []): object
{
    $recorder = new class($offline) extends EscposRenderer
    {
        public array $jobs = [];

        public function __construct(public array $offline) {}

        public function print(Document $document, Printer $printer, int $copies = 1): void
        {
            if (in_array($printer->name, $this->offline, true)) {
                throw new RuntimeException('Connection refused');
            }
            $this->jobs[] = ['printer' => $printer->id, 'text' => $document->toText()];
        }

        public function count(string $printerId, string $kind): int
        {
            $marker = ['kot' => 'KOT #', 'bill' => 'Bill No:', 'test' => 'TEST PRINT'][$kind];

            return collect($this->jobs)->where('printer', $printerId)->filter(fn ($j) => str_contains($j['text'], $marker))->count();
        }
    };

    app()->instance(EscposRenderer::class, $recorder);

    return $recorder;
}

/** How many tickets of a kind (kot | bill | test) a printer got. Needs $this->printer = fakePrinting(). */
function printedOn(string $printerId, string $kind): int
{
    return test()->printer->count($printerId, $kind);
}
