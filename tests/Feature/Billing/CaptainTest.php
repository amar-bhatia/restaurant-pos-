<?php

use Modules\Billing\Models\Kot;
use Modules\Billing\Models\Order;

require_once __DIR__.'/BillingTestCase.php';

beforeEach(function () {
    $this->printer = fakePrinting();
    [$this->tenant, $this->outlet, $this->owner] = signInToOutlet('Owner');
    $this->f = billingFixture();
    $this->captain = makeUser($this->tenant, 'Captain', ['username' => 'ravi']);
});

it('sends captains to their phone screen after signing in', function () {
    auth()->logout();

    $this->post('/login', ['login' => 'ravi', 'password' => 'secret123'])->assertRedirect(route('captain'));
});

it('keeps sending everyone else to the dashboard', function () {
    auth()->logout();
    makeUser($this->tenant, 'Cashier', ['username' => 'meera']);

    $this->post('/login', ['login' => 'meera', 'password' => 'secret123'])->assertRedirect(route('dashboard'));
});

it('redirects captains from the billing screen to the phone screen', function () {
    $this->actingAs($this->captain);

    $this->get(route('pos.index'))->assertRedirect(route('captain'));
    $this->get(route('captain'))->assertOk()->assertSee('Send KOT')->assertSee('Paneer Tikka')->assertSee('Main Hall');
});

it('lets a captain take a table\'s order and send it to the kitchen', function () {
    $this->actingAs($this->captain);

    $order = placeOrder(['table_id' => $this->f['t1']->id, 'pax' => 4, 'lines' => [line($this->f['naan'], 2)]])->assertCreated()->json('order');
    $this->postJson(route('pos.orders.kot', $order['id']), ['lines' => [line($this->f['coffee'])]])->assertOk();

    expect(Order::sole()->captain_id)->toBe($this->captain->id)
        ->and(Kot::count())->toBe(2)
        ->and(printedOn($this->f['kitchenPrinter']->id, 'kot'))->toBe(1)
        ->and(printedOn($this->f['barPrinter']->id, 'kot'))->toBe(1);

    // Money stays at the counter.
    $this->postJson(route('pos.orders.bill', $order['id']))->assertOk();          // asking for the bill is allowed
    $this->postJson(route('pos.orders.settle', $order['id']), ['payments' => [['method' => 'cash', 'amount' => 263]]])->assertForbidden();
});

it('lets managers open the phone screen too, and keeps kitchen staff out', function () {
    $this->get(route('captain'))->assertOk()->assertSee('Billing screen');

    $this->actingAs(makeUser($this->tenant, 'Kitchen'));
    $this->get(route('captain'))->assertForbidden();
});
