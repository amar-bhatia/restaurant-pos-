<?php

use Mike42\Escpos\PrintConnectors\DummyPrintConnector;
use Mike42\Escpos\PrintConnectors\PrintConnector;
use Modules\Billing\Models\BusinessDay;
use Modules\Billing\Models\CashEntry;
use Modules\Billing\Models\Kot;
use Modules\Billing\Models\Order;
use Modules\Billing\Printing\EscposRenderer;
use Modules\Billing\Printing\TicketBuilder;
use Modules\Setup\Models\Printer;

require_once __DIR__.'/BillingTestCase.php';

beforeEach(function () {
    $this->printer = fakePrinting();
    [$this->tenant, $this->outlet, $this->user] = signInToOutlet('Owner');
    $this->outlet->update(['gstin' => '27ABCDE1234F1Z5', 'address' => '12 Hill Road', 'settings' => ['bill_footer' => 'Visit again!']]);
    $this->f = billingFixture();
});

function settledPickup(array $lines, array $payments): Order
{
    return Order::find(placeOrder(['order_type' => 'pickup', 'action' => 'settle', 'lines' => $lines, 'payments' => $payments])->assertCreated()->json('order.id'));
}

it('opens the business day with the first order and keeps it until day end', function () {
    expect(BusinessDay::count())->toBe(0);
    $order = settledPickup([line($this->f['naan'])], [['method' => 'cash', 'amount' => 53]]);

    $day = BusinessDay::sole();
    expect($order->business_day_id)->toBe($day->id)->and($day->isOpen())->toBeTrue();

    settledPickup([line($this->f['naan'])], [['method' => 'cash', 'amount' => 53]]);
    expect(BusinessDay::count())->toBe(1);
});

it('refuses the day end while orders are running', function () {
    placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan'])]]);

    $this->post(route('billing.day.close'), ['denominations' => []])->assertSessionHas('error', fn ($m) => str_contains($m, '1 running order'));
    expect(BusinessDay::sole()->isOpen())->toBeTrue();
});

it('closes the day with a cash count and a frozen summary', function () {
    settledPickup([line($this->f['naan'], 2)], [['method' => 'cash', 'amount' => 105]]);                     // 100 + 5
    settledPickup([line($this->f['coffee'])], [['method' => 'upi', 'amount' => 158]]);                     // 150 + 7.5 → 158
    $cancelled = Order::find(placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan'])]])->json('order.id'));
    $this->postJson(route('pos.orders.cancel', $cancelled), ['reason' => 'Walked out']);

    $this->post(route('billing.day.opening-cash'), ['opening_cash' => 500]);
    $this->post(route('billing.day.cash'), ['type' => 'expense', 'amount' => 40, 'reason' => 'Milk']);
    $this->post(route('billing.day.cash'), ['type' => 'in', 'amount' => 100, 'reason' => 'Change float']);

    $this->get(route('billing.day.index'))->assertOk()->assertSee('Milk')->assertSee('665.00');   // 500 + 105 + 100 − 40

    $this->post(route('billing.day.close'), ['denominations' => [500 => 1, 100 => 1, 50 => 1, 10 => 1], 'note' => 'All good'])
        ->assertRedirect();

    $day = BusinessDay::sole();
    expect($day->isOpen())->toBeFalse()
        ->and($day->summary)->toMatchArray([
            'orders' => 2, 'cancelled_orders' => 1, 'gross_sales' => 250.0, 'net_sales' => 263.0,
            'by_payment' => ['cash' => 105.0, 'upi' => 158.0], 'expected_cash' => 665.0, 'counted_cash' => 660.0, 'cash_difference' => -5.0,
        ])
        ->and($day->summary['taxes'])->toBe(['CGST 2.5%' => 6.25, 'SGST 2.5%' => 6.25]);

    $this->get(route('billing.day.report', $day))->assertOk()->assertSee('263.00')->assertSee('All good');

    // The next order starts a new day.
    settledPickup([line($this->f['naan'])], [['method' => 'cash', 'amount' => 53]]);
    expect(BusinessDay::count())->toBe(2)->and(CashEntry::count())->toBe(2);
});

it('lets only managers run the day end', function () {
    settledPickup([line($this->f['naan'])], [['method' => 'cash', 'amount' => 53]]);
    $this->actingAs(makeUser($this->tenant, 'Cashier'));

    $this->get(route('billing.day.index'))->assertOk()->assertSee('Only managers can run the day end');
    $this->post(route('billing.day.close'), ['denominations' => []])->assertForbidden();
});

it('lays out a KOT for the kitchen', function () {
    placeOrder(['table_id' => $this->f['t1']->id, 'pax' => 2, 'lines' => [
        line($this->f['tikka'], 2, ['variation_id' => $this->f['full']->id, 'addon_ids' => [$this->f['mint']->id], 'note' => 'no onion']),
    ]]);

    $text = app(TicketBuilder::class)->kot(Kot::sole(), 80)->toText();

    expect($text)->toContain('KOT')->toContain('Kitchen')->toContain('Table T1')->toContain('Guests: 2')
        ->toContain('Paneer Tikka (Full)')->toContain('+ Mint Chutney')->toContain('>> no onion')
        ->and(collect(explode("\n", $text))->max(fn ($l) => mb_strwidth($l)))->toBeLessThanOrEqual(48);
});

it('lays out a GST bill that fits narrow paper too', function () {
    $order = settledPickup([line($this->f['naan'], 2), line($this->f['coffee'])], [['method' => 'cash', 'amount' => 263, 'tendered' => 500]]);

    $wide = app(TicketBuilder::class)->bill($order, 80)->toText();
    expect($wide)->toContain('TAX INVOICE')->toContain('GSTIN: 27ABCDE1234F1Z5')->toContain('Bill No: 1')
        ->toContain('Butter Naan')->toContain('CGST @2.5%')->toContain('6.25')->toContain('TOTAL')->toContain('263.00')
        ->toContain('Paid by Cash')->toContain('500.00 / 237.00')->toContain('Visit again!');

    $narrow = app(TicketBuilder::class)->bill($order, 58)->toText();
    expect(collect(explode("\n", $narrow))->max(fn ($l) => mb_strwidth($l)))->toBeLessThanOrEqual(32);

    expect(app(TicketBuilder::class)->bill($order, 80, duplicate: true)->toText())->toContain('(DUPLICATE)');
});

it('sends real ESC/POS bytes to the printer and marks the KOT printed', function () {
    // The real driver, with the network socket swapped for an in-memory connector.
    $captured = new class extends EscposRenderer
    {
        public array $outputs = [];

        public function connect(Printer $printer): PrintConnector
        {
            return new class($this) extends DummyPrintConnector
            {
                public function __construct(private $renderer)
                {
                    parent::__construct();
                }

                public function finalize(): void
                {
                    $this->renderer->outputs[] = $this->getData();
                    parent::finalize();
                }
            };
        }
    };
    $this->app->instance(EscposRenderer::class, $captured);

    placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan'])]])->assertJsonPath('print_url', null);

    expect($captured->outputs)->toHaveCount(1)
        ->and($captured->outputs[0])->toContain('Butter Naan')->toContain("\x1dV")   // GS V = paper cut
        ->and(Kot::sole()->printed_at)->not->toBeNull();
});

it('prints a test page from the printers screen, and says when the printer is off', function () {
    $this->post(route('setup.printers.test', $this->f['counter']))->assertSessionHas('success', 'Test page printed on Counter.');
    expect($this->printer->count($this->f['counter']->id, 'test'))->toBe(1);

    $this->printer->offline = ['Counter'];
    $this->post(route('setup.printers.test', $this->f['counter']))->assertSessionHas('error', fn ($m) => str_contains($m, 'Could not reach Counter'));
});

it('reprints a bill as a duplicate, with permission', function () {
    $order = settledPickup([line($this->f['naan'])], [['method' => 'cash', 'amount' => 53]]);

    $this->postJson(route('pos.orders.reprint', $order))->assertOk()->assertJsonPath('print_url', null);
    expect(collect($this->printer->jobs)->last()['text'])->toContain('(DUPLICATE)');

    $this->actingAs(makeUser($this->tenant, 'Captain'));
    $this->postJson(route('pos.orders.reprint', $order))->assertForbidden();
});
