<?php

use Modules\Billing\Models\Order;

require_once __DIR__.'/Billing/BillingTestCase.php';

it('shows the manual to any signed-in user, but not to guests', function () {
    $this->get(route('help'))->assertRedirect(route('login'));

    [$tenant] = signInToOutlet('Captain');
    $this->get(route('help'))->assertOk()->assertSee('User manual')->assertSee('Getting started')->assertSee('Questions and fixes');
});

it('covers every part of the app in the manual', function () {
    signInToOutlet('Owner');

    $page = $this->get(route('help'))->assertOk();

    foreach (['start', 'setup', 'menu', 'billing', 'captain', 'printing', 'orders', 'dayend', 'staff', 'faq'] as $section) {
        $page->assertSee('id="'.$section.'"', false);
    }
    foreach (['Keyboard shortcuts', 'Taking an order', 'Cash and the day end', 'Import and export', 'Printers', 'Roles'] as $topic) {
        $page->assertSee($topic);
    }
});

it('builds the "who can do what" table from the real built-in roles', function () {
    signInToOutlet('Owner');

    $matrix = $this->get(route('help'))->viewData('matrix');

    expect($matrix->keys()->all())->toBe(['Owner', 'Manager', 'Cashier', 'Captain', 'Kitchen'])
        ->and(collect($matrix['Owner'])->every(fn ($allowed) => $allowed))->toBeTrue()
        ->and($matrix['Captain']['Take orders and send KOTs'])->toBeTrue()
        ->and($matrix['Captain']['Print bills and take payment'])->toBeFalse()
        ->and($matrix['Cashier']['Print bills and take payment'])->toBeTrue()
        ->and($matrix['Cashier']['Cancel items already in the kitchen'])->toBeFalse()
        ->and($matrix['Manager']['Run the day end'])->toBeTrue()
        ->and($matrix['Manager']['Manage staff and roles'])->toBeFalse();
});

it('puts a Help button on every kind of screen', function () {
    signInToOutlet('Owner');
    $f = billingFixture();

    // Admin screens link to the matching part of the manual.
    $this->get(route('menu.items.index'))->assertSee(route('help').'#menu', false);
    $this->get(route('setup.printers.index'))->assertSee(route('help').'#setup', false);
    $this->get(route('setup.staff.index'))->assertSee(route('help').'#staff', false);
    $this->get(route('billing.day.index'))->assertSee(route('help').'#dayend', false);
    $this->get(route('dashboard'))->assertSee(route('help'), false);

    // The billing and phone screens open it in a new tab so no work is lost.
    $this->get(route('pos.index'))->assertSee(route('help').'#billing" target="_blank"', false);
    $this->get(route('captain'))->assertSee(route('help').'#captain" target="_blank"', false);
});

it('lets staff print a KOT again from the order page', function () {
    $this->printer = fakePrinting();
    signInToOutlet('Owner');
    $f = billingFixture();

    $order = Order::find(placeOrder(['table_id' => $f['t1']->id, 'lines' => [line($f['naan'], 2)]])->json('order.id'));
    $kot = $order->kots()->sole();

    $this->get(route('billing.orders.show', $order))->assertSee(route('billing.orders.print', [$order, 'kots' => [$kot->id]]), false);
    $this->get(route('billing.orders.print', [$order, 'kots' => [$kot->id]]))->assertOk()->assertSee('Butter Naan')->assertSee('KOT #1');
});

it('writes negative rupee amounts with the sign first', function () {
    expect(rupees(-0.26))->toBe('−₹0.26')
        ->and(rupees(1234.5))->toBe('₹1,234.50')
        ->and(rupees(0))->toBe('₹0.00')
        ->and(rupees(null))->toBe('₹0.00');
});
