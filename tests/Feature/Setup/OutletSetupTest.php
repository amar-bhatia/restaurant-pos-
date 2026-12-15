<?php

use Modules\Menu\Models\Category;
use Modules\Menu\Models\Item;
use Modules\Setup\Models\Area;
use Modules\Setup\Models\DiningTable;
use Modules\Setup\Models\Printer;
use Modules\Setup\Models\Station;
use Modules\Setup\Models\TaxGroup;

beforeEach(function () {
    [$this->tenant, $this->outlet, $this->user] = signInToOutlet();
});

it('saves outlet details and bill settings', function () {
    $this->get(route('setup.outlet.edit'))->assertOk();

    $this->put(route('setup.outlet.update'), [
        'name' => 'Spice Route Bandra', 'code' => 'bdr', 'state_code' => '27', 'gstin' => '27abcde1234f1z5', 'fssai' => '12345678901234',
        'settings' => ['prices_include_tax' => '1', 'service_charge_percent' => '5', 'service_charge_order_types' => ['dine_in'],
            'round_off' => 'nearest', 'default_order_type' => 'dine_in', 'bill_footer' => 'Thank you', 'show_fssai_on_bill' => '1'],
    ])->assertSessionHasNoErrors();

    $outlet = $this->outlet->fresh();
    expect($outlet->code)->toBe('BDR')
        ->and($outlet->gstin)->toBe('27ABCDE1234F1Z5')
        ->and($outlet->setting('prices_include_tax'))->toBeTrue()
        ->and((float) $outlet->setting('service_charge_percent'))->toBe(5.0)
        ->and($outlet->setting('bill_footer'))->toBe('Thank you');
});

it('rejects an invalid GSTIN', function () {
    $this->put(route('setup.outlet.update'), ['name' => 'X', 'code' => 'X', 'gstin' => 'NOTAGSTIN', 'settings' => ['round_off' => 'none', 'default_order_type' => 'dine_in', 'service_charge_percent' => 0]])
        ->assertSessionHasErrors('gstin');
});

it('creates areas and numbered runs of tables', function () {
    $this->post(route('setup.areas.store'), ['name' => 'AC Hall'])->assertSessionHasNoErrors();
    $area = Area::sole();

    $this->post(route('setup.tables.store'), ['area_id' => $area->id, 'prefix' => 'T', 'from' => 1, 'to' => 5, 'capacity' => 4])
        ->assertSessionHasNoErrors();

    expect(DiningTable::orderBy('sort_order')->pluck('name')->all())->toBe(['T1', 'T2', 'T3', 'T4', 'T5'])
        ->and(DiningTable::first()->outlet_id)->toBe($this->outlet->id);

    // Overlapping run is refused, nothing half-created.
    $this->post(route('setup.tables.store'), ['area_id' => $area->id, 'prefix' => 'T', 'from' => 4, 'to' => 8, 'capacity' => 4])
        ->assertSessionHasErrors('from');
    expect(DiningTable::count())->toBe(5);

    $this->get(route('setup.areas.index'))->assertOk()->assertSee('AC Hall')->assertSee('T5');
});

it('edits and deletes tables, and deleting an area removes its tables', function () {
    $area = Area::create(['name' => 'Garden']);
    $other = Area::create(['name' => 'Rooftop']);
    $table = DiningTable::create(['area_id' => $area->id, 'name' => 'G1', 'capacity' => 2]);
    DiningTable::create(['area_id' => $area->id, 'name' => 'G2', 'capacity' => 2]);

    $this->put(route('setup.tables.update', $table), ['name' => 'R1', 'area_id' => $other->id, 'capacity' => 6, 'is_active' => 1])
        ->assertSessionHasNoErrors();
    expect($table->fresh())->name->toBe('R1')->area_id->toBe($other->id)->capacity->toBe(6);

    $this->delete(route('setup.areas.destroy', $area))->assertSessionHasNoErrors();
    expect(DiningTable::pluck('name')->all())->toBe(['R1']);
});

it('cannot reach another restaurant\'s rows by id', function () {
    [$otherTenant, $otherOutlet] = makeTenant('Other Brand');
    $foreign = tap((new Area)->forceFill(['tenant_id' => $otherTenant->id, 'outlet_id' => $otherOutlet->id, 'name' => 'Secret']))->save();
    $foreignStation = Station::withoutGlobalScopes()->where('tenant_id', $otherTenant->id)->first();

    $this->put(route('setup.areas.update', $foreign->id), ['name' => 'Hacked'])->assertNotFound();
    $this->delete(route('setup.stations.destroy', $foreignStation->id))->assertNotFound();

    expect(Area::withoutGlobalScopes()->find($foreign->id))->name->toBe('Secret')->tenant_id->toBe($otherTenant->id);
});

it('manages kitchen stations but keeps ones that items still use', function () {
    $this->post(route('setup.stations.store'), ['name' => 'Tandoor'])->assertSessionHasNoErrors();
    $tandoor = Station::where('name', 'Tandoor')->sole();

    $this->post(route('setup.stations.store'), ['name' => 'tandoor'])->assertSessionHasErrors('name');

    $category = Category::create(['name' => 'Breads']);
    Item::create(['category_id' => $category->id, 'name' => 'Naan', 'price' => 40, 'station_id' => $tandoor->id]);

    $this->delete(route('setup.stations.destroy', $tandoor))->assertSessionHas('error');
    expect($tandoor->fresh())->not->toBeNull();
});

it('adds network printers with KOT stations', function () {
    $kitchen = Station::where('name', 'Kitchen')->value('id');

    $this->post(route('setup.printers.store'), [
        'name' => 'Kitchen', 'connection' => 'network', 'address' => '192.168.1.50', 'port' => 9100,
        'paper_width' => 80, 'copies' => 1, 'station_ids' => [$kitchen], 'prints_bills' => 0, 'is_active' => 1,
    ])->assertRedirect(route('setup.printers.index'));

    $printer = Printer::sole();
    expect($printer->printsStation($kitchen))->toBeTrue()->and($printer->prints_bills)->toBeFalse();

    $this->post(route('setup.printers.store'), ['name' => 'Bad', 'connection' => 'network', 'address' => 'not-an-ip', 'paper_width' => 80, 'copies' => 1])
        ->assertSessionHasErrors('address');
});

it('manages tax groups', function () {
    $this->post(route('setup.tax-groups.store'), [
        'name' => 'GST 12%', 'components' => [['name' => 'cgst', 'rate' => '6'], ['name' => 'sgst', 'rate' => '6']],
    ])->assertRedirect(route('setup.tax-groups.index'));

    $group = TaxGroup::where('name', 'GST 12%')->sole();
    expect($group->components[0]['name'])->toBe('CGST')->and($group->totalRate())->toBe(12.0);

    $this->get(route('setup.tax-groups.index'))->assertOk()->assertSee('GST 12%');
});

it('keeps setup screens away from staff without permission', function () {
    $captain = makeUser($this->tenant, 'Captain');
    $this->actingAs($captain);

    $this->get(route('setup.areas.index'))->assertForbidden();
    $this->get(route('setup.tax-groups.index'))->assertForbidden();
    $this->get('/')->assertOk()->assertDontSee('Areas &amp; tables', false);
});
