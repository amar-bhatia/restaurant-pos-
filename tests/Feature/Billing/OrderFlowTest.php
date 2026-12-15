<?php

use App\Core\Models\AuditLog;
use Modules\Billing\Models\Kot;
use Modules\Billing\Models\Order;
use Modules\Billing\Models\Payment;
use Modules\Setup\Models\Printer;

require_once __DIR__.'/BillingTestCase.php';

beforeEach(function () {
    $this->printer = fakePrinting();
    [$this->tenant, $this->outlet, $this->user] = signInToOutlet('Owner');
    $this->f = billingFixture();
});

it('opens a dine-in order and sends one KOT per station to that station\'s printer', function () {
    $response = placeOrder([
        'table_id' => $this->f['t1']->id, 'pax' => 3,
        'lines' => [line($this->f['tikka'], 1, ['variation_id' => $this->f['full']->id, 'addon_ids' => [$this->f['mint']->id], 'note' => 'less spicy']),
            line($this->f['naan'], 2), line($this->f['coffee'])],
    ])->assertCreated();

    $order = Order::sole();
    expect($order->status->value)->toBe('open')
        ->and($order->order_no)->toBe(1)
        ->and($order->table_id)->toBe($this->f['t1']->id)
        ->and($response->json('order.lines'))->toHaveCount(3);

    $kots = Kot::orderBy('kot_no')->get();
    expect($kots)->toHaveCount(2)
        ->and($kots->pluck('station_id')->sort()->values()->all())->toBe(collect([$this->f['kitchen'], $this->f['bar']])->sort()->values()->all())
        ->and($order->items()->whereNull('kot_id')->count())->toBe(0);

    $kitchenKot = $kots->firstWhere('station_id', $this->f['kitchen']);
    expect(collect($kitchenKot->lines)->firstWhere('name', 'Paneer Tikka (Full)'))
        ->toMatchArray(['quantity' => 1, 'note' => 'less spicy', 'addons' => ['Mint Chutney']]);

    expect(printedOn($this->f['kitchenPrinter']->id, 'kot'))->toBe(1)
        ->and(printedOn($this->f['barPrinter']->id, 'kot'))->toBe(1)
        ->and(printedOn($this->f['counter']->id, 'kot'))->toBe(0);

    $table = collect($this->getJson(route('pos.floor'))->json('areas'))->flatMap(fn ($a) => $a['tables'])->firstWhere('name', 'T1');
    expect($table['status'])->toBe('open')->and($table['order_id'])->toBe($order->id);
});

it('prices lines on the server: variation, add-ons and area prices', function () {
    placeOrder(['table_id' => $this->f['ac1']->id, 'lines' => [
        line($this->f['tikka'], 1, ['variation_id' => $this->f['half']->id, 'addon_ids' => [$this->f['mint']->id], 'unit_price' => 1]),
        line($this->f['coffee']),
    ]])->assertCreated();

    $lines = Order::sole()->items->keyBy('name');
    expect($lines['Paneer Tikka (Half)']->unit_price)->toBe('200.00')     // 180 + 20 dip; the client's price is ignored
        ->and($lines['Cold Coffee']->unit_price)->toBe('170.00');        // AC Hall price
});

it('refuses bad lines', function (callable $line, string $message) {
    placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [$line($this->f)]])
        ->assertUnprocessable()->assertJson(['message' => $message]);
    expect(Order::count())->toBe(0);
})->with([
    'missing variation' => [fn ($f) => line($f['tikka']), 'Choose a variation for Paneer Tikka.'],
    'foreign add-on' => [fn ($f) => line($f['naan'], 1, ['addon_ids' => [$f['mint']->id]]), 'That add-on is not available for Butter Naan.'],
]);

it('keeps one running order per table', function () {
    placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan'])]])->assertCreated();

    placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan'])]])
        ->assertUnprocessable()->assertJson(['message' => 'Table T1 already has a running order.']);
});

it('adds rounds of items with new KOT numbers, then bills with the next bill number', function () {
    $order = Order::find(placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan'], 2)]])->json('order.id'));

    $this->postJson(route('pos.orders.kot', $order), ['lines' => [line($this->f['coffee'])]])->assertOk();
    expect(Kot::orderBy('kot_no')->pluck('kot_no')->all())->toBe([1, 2]);

    // Items added and billed in one step are sent to the kitchen first.
    $response = $this->postJson(route('pos.orders.bill', $order), ['lines' => [line($this->f['naan'])]])->assertOk();

    $order->refresh();
    expect($order->status->value)->toBe('billed')
        ->and($order->bill_no)->toBe('1')
        ->and(Kot::count())->toBe(3)
        ->and((float) $order->sub_total)->toBe(300.0)          // 3 naan + coffee
        ->and((float) $order->tax_total)->toBe(15.0)
        ->and((float) $order->grand_total)->toBe(315.0)
        ->and($response->json('print_url'))->toBeNull()
        ->and(printedOn($this->f['counter']->id, 'bill'))->toBe(1);

    $this->postJson(route('pos.orders.kot', $order), ['lines' => [line($this->f['naan'])]])
        ->assertUnprocessable()->assertJson(['message' => 'Reopen the bill before adding items.']);
});

it('numbers bills with the outlet prefix', function () {
    $this->outlet->update(['settings' => ['bill_prefix' => 'BDR/']]);

    placeOrder(['order_type' => 'pickup', 'action' => 'bill', 'lines' => [line($this->f['naan'])]]);
    placeOrder(['order_type' => 'pickup', 'action' => 'bill', 'lines' => [line($this->f['naan'])]]);

    expect(Order::orderBy('order_no')->pluck('bill_no')->all())->toBe(['BDR/1', 'BDR/2']);
});

it('settles with split payments and frees the table', function () {
    $order = Order::find(placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan'], 4)]])->json('order.id'));
    // 200 + 5% = 210

    $this->postJson(route('pos.orders.settle', $order), ['payments' => [['method' => 'cash', 'amount' => 100]]])
        ->assertUnprocessable()->assertJson(['message' => 'Payments ₹100.00 are less than the bill ₹210.00.']);

    $this->postJson(route('pos.orders.settle', $order), ['payments' => [
        ['method' => 'cash', 'amount' => 110, 'tendered' => 200],
        ['method' => 'upi', 'amount' => 100, 'reference' => 'UPI123'],
    ]])->assertOk()->assertJsonPath('order.status', 'settled');

    $order->refresh();
    expect((float) $order->paid_total)->toBe(210.0)
        ->and($order->bill_no)->toBe('1')
        ->and(Payment::where('method', 'cash')->sole()->tendered)->toBe('200.00');

    $table = collect($this->getJson(route('pos.floor'))->json('areas'))->flatMap(fn ($a) => $a['tables'])->firstWhere('name', 'T1');
    expect($table['status'])->toBe('vacant');
});

it('does quick billing for a pick-up in one step, and rolls back if payment is wrong', function () {
    placeOrder(['order_type' => 'pickup', 'action' => 'settle', 'customer_name' => 'Asha', 'lines' => [line($this->f['coffee'])],
        'payments' => [['method' => 'card', 'amount' => 999]]])
        ->assertUnprocessable();
    expect(Order::count())->toBe(0);

    placeOrder(['order_type' => 'pickup', 'action' => 'settle', 'lines' => [line($this->f['coffee'])],
        'payments' => [['method' => 'card', 'amount' => 158]]])                 // 150 + 7.50 → 158 rounded
        ->assertCreated()->assertJsonPath('order.status', 'settled');
});

it('cancels sent items with a kitchen slip, and needs a reason', function () {
    $order = Order::find(placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan'], 3)]])->json('order.id'));
    $line = $order->items->first();

    $this->postJson(route('pos.orders.lines.cancel', [$order, $line]), ['quantity' => 1])->assertJsonValidationErrors('reason');

    $this->postJson(route('pos.orders.lines.cancel', [$order, $line]), ['quantity' => 1, 'reason' => 'Customer changed mind'])->assertOk();

    $cancelKot = Kot::where('type', 'cancel')->sole();
    expect($cancelKot->lines[0])->toMatchArray(['name' => 'Butter Naan', 'quantity' => 1])
        ->and($cancelKot->reason)->toBe('Customer changed mind')
        ->and($line->fresh()->activeQuantity())->toBe(2.0)
        ->and((float) $order->fresh()->sub_total)->toBe(100.0)
        ->and(printedOn($this->f['kitchenPrinter']->id, 'kot'))->toBe(2)
        ->and(AuditLog::where('event', 'kot.item_cancelled')->exists())->toBeTrue();
});

it('lets captains take orders but not cancel what the kitchen already has', function () {
    $this->actingAs(makeUser($this->tenant, 'Captain'));
    $order = Order::find(placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan'])]])->assertCreated()->json('order.id'));

    $this->postJson(route('pos.orders.lines.cancel', [$order, $order->items->first()]), ['quantity' => 1, 'reason' => 'x'])->assertForbidden();
    $this->postJson(route('pos.orders.settle', $order), ['payments' => [['method' => 'cash', 'amount' => 53]]])->assertForbidden();
    $this->postJson(route('pos.orders.discount', $order), ['type' => 'percent', 'value' => 5, 'reason' => 'x'])->assertForbidden();
});

it('limits discounts for staff without the unlimited-discount right', function () {
    $order = Order::find(placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan'], 4)]])->json('order.id'));
    $this->actingAs(makeUser($this->tenant, 'Cashier'));

    $this->postJson(route('pos.orders.discount', $order), ['type' => 'percent', 'value' => 10])->assertJsonValidationErrors('reason');
    $this->postJson(route('pos.orders.discount', $order), ['type' => 'percent', 'value' => 15, 'reason' => 'Friend'])
        ->assertUnprocessable()->assertJson(['message' => 'You can give at most 10% discount. Ask a manager for more.']);
    $this->postJson(route('pos.orders.discount', $order), ['type' => 'amount', 'value' => 20, 'reason' => 'Regular'])->assertOk();

    $order->refresh();
    expect((float) $order->discount_amount)->toBe(20.0)
        ->and((float) $order->grand_total)->toBe(189.0);       // (200 − 20) × 1.05

    $this->actingAs($this->user);                              // owner: no limit
    $this->postJson(route('pos.orders.discount', $order), ['type' => 'percent', 'value' => 50, 'reason' => 'Owner\'s guest'])->assertOk();
});

it('reopens a printed bill, keeping its number', function () {
    $order = Order::find(placeOrder(['table_id' => $this->f['t1']->id, 'action' => 'bill', 'lines' => [line($this->f['naan'])]])->json('order.id'));
    $this->actingAs(makeUser($this->tenant, 'Cashier'));
    $this->postJson(route('pos.orders.reopen', $order))->assertForbidden();

    $this->actingAs($this->user);
    $this->postJson(route('pos.orders.reopen', $order))->assertOk()->assertJsonPath('order.status', 'open');
    $this->postJson(route('pos.orders.bill', $order), ['lines' => [line($this->f['naan'])]])->assertOk();

    expect($order->fresh()->bill_no)->toBe('1')->and(Order::max('bill_seq'))->toBe(1);
});

it('cancels an order with a reason and slips for the kitchen', function () {
    $order = Order::find(placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan']), line($this->f['coffee'])]])->json('order.id'));

    $this->postJson(route('pos.orders.cancel', $order))->assertJsonValidationErrors('reason');
    $this->postJson(route('pos.orders.cancel', $order), ['reason' => 'Guests left'])->assertOk()->assertJsonPath('order.status', 'cancelled');

    expect(Kot::where('type', 'cancel')->count())->toBe(2)
        ->and(AuditLog::where('event', 'bill.cancelled')->value('reason'))->toBe('Guests left');
});

it('moves an order to a free table and merges another table into it', function () {
    $a = Order::find(placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan'])]])->json('order.id'));
    $b = Order::find(placeOrder(['table_id' => $this->f['t2']->id, 'lines' => [line($this->f['coffee'])]])->json('order.id'));

    $this->postJson(route('pos.orders.move', $a), ['table_id' => $this->f['t2']->id])->assertUnprocessable();
    $this->postJson(route('pos.orders.move', $a), ['table_id' => $this->f['ac1']->id])->assertOk();
    expect($a->fresh()->table_id)->toBe($this->f['ac1']->id);

    $this->postJson(route('pos.orders.merge', $a), ['source_order_id' => $b->id])->assertOk();
    expect($a->fresh()->items)->toHaveCount(2)
        ->and((float) $a->fresh()->sub_total)->toBe(200.0)
        ->and($b->fresh()->status->value)->toBe('cancelled');
});

it('blocks items marked out of stock', function () {
    $this->postJson(route('pos.items.availability', $this->f['coffee']))->assertJson(['out_of_stock' => true]);

    placeOrder(['order_type' => 'pickup', 'lines' => [line($this->f['coffee'])]])
        ->assertUnprocessable()->assertJson(['message' => 'Cold Coffee is out of stock.']);

    $this->postJson(route('pos.items.availability', $this->f['coffee']))->assertJson(['out_of_stock' => false]);
});

it('quotes the same totals the bill ends up with', function () {
    $lines = [line($this->f['tikka'], 2, ['variation_id' => $this->f['full']->id]), line($this->f['coffee'], 3)];

    $quote = $this->postJson(route('pos.quote'), ['order_type' => 'dine_in', 'area_id' => $this->f['main']->id, 'lines' => $lines])->assertOk()->json();
    $order = placeOrder(['table_id' => $this->f['t1']->id, 'action' => 'bill', 'lines' => $lines])->json('order');

    expect($quote['grand_total'])->toEqual($order['totals']['grand_total'])
        ->and($quote['tax_total'])->toEqual($order['totals']['tax_total'])
        ->and($quote['new_line_prices'])->toBe([320, 150]);
});

it('prints from the browser what no printer can take', function () {
    $this->f['counter']->update(['is_active' => false]);
    $this->printer->offline = ['Kitchen'];

    $response = placeOrder(['order_type' => 'pickup', 'action' => 'bill', 'lines' => [line($this->f['naan']), line($this->f['coffee'])]]);
    $kitchenKot = Kot::where('station_id', $this->f['kitchen'])->sole();

    // Bar KOT printed; the kitchen printer is down and there is no bill printer, so both come back for the browser.
    expect(printedOn($this->f['barPrinter']->id, 'kot'))->toBe(1)
        ->and($kitchenKot->printed_at)->toBeNull()
        ->and($response->json('print_errors'))->toBe(['Printer "Kitchen" did not respond. Printing from the browser instead.'])
        ->and($response->json('print_url'))->toContain('bill=1')->toContain($kitchenKot->id);

    $this->get($response->json('print_url'))->assertOk()->assertSee('Butter Naan')->assertSee('KOT #')->assertSee('TOTAL');
});

it('needs no printers at all: everything prints from the browser', function () {
    Printer::query()->delete();

    $response = placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan']), line($this->f['coffee'])]]);

    expect($response->json('print_errors'))->toBe([])
        ->and($response->json('print_url'))->not->toBeNull();
    $this->get($response->json('print_url'))->assertOk()->assertSee('Butter Naan')->assertSee('Cold Coffee');
});

it('renders the billing screen, order list and order page', function () {
    $order = Order::find(placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan'])]])->json('order.id'));

    $this->get(route('pos.index'))->assertOk()->assertSee('Paneer Tikka')->assertSee('Main Hall');
    $this->get(route('billing.orders.index'))->assertOk()->assertSee('Table T1');
    $this->get(route('billing.orders.show', $order))->assertOk()->assertSee('Butter Naan');
    $this->getJson(route('pos.orders.show', $order))->assertOk()->assertJsonPath('label', 'Table T1');
});

it('keeps kitchen staff out of billing', function () {
    $this->actingAs(makeUser($this->tenant, 'Kitchen'));

    $this->get(route('pos.index'))->assertForbidden();
    placeOrder(['order_type' => 'pickup', 'lines' => [line($this->f['naan'])]])->assertForbidden();
});
