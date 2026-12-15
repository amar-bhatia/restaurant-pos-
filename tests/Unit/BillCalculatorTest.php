<?php

use Modules\Billing\Services\BillCalculator;

const GST5 = [['name' => 'CGST', 'rate' => 2.5], ['name' => 'SGST', 'rate' => 2.5]];
const GST18 = [['name' => 'CGST', 'rate' => 9], ['name' => 'SGST', 'rate' => 9]];

function calcLine(float $qty, float $price, array $taxes = GST5, array $extra = []): array
{
    return ['quantity' => $qty, 'unit_price' => $price, 'taxes' => $taxes] + $extra;
}

function calcBill(array $lines, array $options = []): array
{
    return (new BillCalculator)->calculate($lines, $options);
}

it('adds GST on top of exclusive prices and rounds to the rupee', function () {
    $b = calcBill([calcLine(2, 100), calcLine(1, 50)]);

    expect($b['sub_total'])->toBe(250.0)
        ->and($b['tax_total'])->toBe(12.5)
        ->and($b['tax_breakdown'])->toBe([
            ['name' => 'CGST', 'rate' => 2.5, 'taxable' => 250.0, 'amount' => 6.25],
            ['name' => 'SGST', 'rate' => 2.5, 'taxable' => 250.0, 'amount' => 6.25],
        ])
        ->and($b['round_off'])->toBe(0.5)
        ->and($b['grand_total'])->toBe(263.0);
});

it('takes tax out of inclusive prices without changing the total', function () {
    $b = calcBill([calcLine(1, 105)], ['prices_include_tax' => true]);

    expect($b['taxable_total'])->toBe(100.0)
        ->and($b['tax_total'])->toBe(5.0)
        ->and($b['grand_total'])->toBe(105.0)
        ->and($b['lines'][0])->toBe(['line_total' => 105.0, 'taxable_amount' => 100.0, 'tax_amount' => 5.0]);
});

it('charges tax on the discounted value', function () {
    $b = calcBill([calcLine(2, 100), calcLine(1, 50)], ['discount_type' => 'percent', 'discount_value' => 10]);

    expect($b['discount_amount'])->toBe(25.0)
        ->and($b['taxable_total'])->toBe(225.0)
        ->and($b['tax_total'])->toBe(11.26)            // 5.63 + 5.63 per component, rounded per component
        ->and($b['grand_total'])->toBe(236.0);
});

it('spreads a flat discount over lines with different tax rates', function () {
    // ₹100 food at 5% and ₹300 drinks at 18%; ₹40 off → ₹10 off the food, ₹30 off the drinks.
    $b = calcBill([calcLine(1, 100, GST5), calcLine(1, 300, GST18)], ['discount_type' => 'amount', 'discount_value' => 40, 'round_off' => 'none']);

    expect($b['lines'][0]['taxable_amount'])->toBe(90.0)
        ->and($b['lines'][1]['taxable_amount'])->toBe(270.0)
        ->and($b['tax_total'])->toBe(round(90 * 0.05 + 270 * 0.18, 2))
        ->and($b['grand_total'])->toBe(round(360 + 4.5 + 48.6, 2));
});

it('never discounts more than the bill', function () {
    $b = calcBill([calcLine(1, 100)], ['discount_type' => 'amount', 'discount_value' => 500]);

    expect($b['discount_amount'])->toBe(100.0)->and($b['grand_total'])->toBe(0.0);
});

it('makes discount shares add up exactly', function () {
    $b = calcBill([calcLine(1, 33.33), calcLine(1, 33.33), calcLine(1, 33.34)], ['discount_type' => 'amount', 'discount_value' => 10, 'round_off' => 'none']);

    expect(round(array_sum(array_column($b['lines'], 'taxable_amount')), 2))->toBe(90.0);
});

it('taxes service charge at the food\'s rate', function () {
    $b = calcBill([calcLine(2, 100)], ['service_charge_percent' => 10]);

    expect($b['service_charge_amount'])->toBe(20.0)
        ->and($b['tax_total'])->toBe(11.0)            // 5% of (200 + 20)
        ->and($b['grand_total'])->toBe(231.0);
});

it('adds only the service charge tax on top of inclusive prices', function () {
    $b = calcBill([calcLine(1, 105)], ['prices_include_tax' => true, 'service_charge_percent' => 10, 'round_off' => 'none']);

    // food: 100 taxable + 5 tax (inside the 105); service charge 10 + 0.50 tax on top.
    expect($b['service_charge_amount'])->toBe(10.0)
        ->and($b['tax_total'])->toBe(5.5)
        ->and($b['grand_total'])->toBe(115.5);
});

it('bills complimentary items at zero but reports their value', function () {
    $b = calcBill([calcLine(1, 200), calcLine(1, 80, GST5, ['is_complimentary' => true])]);

    expect($b['sub_total'])->toBe(200.0)
        ->and($b['complimentary_total'])->toBe(80.0)
        ->and($b['tax_total'])->toBe(10.0)
        ->and($b['grand_total'])->toBe(210.0);
});

it('applies item discounts before the bill discount', function () {
    $b = calcBill([calcLine(1, 200, GST5, ['discount_percent' => 50])], ['discount_type' => 'percent', 'discount_value' => 10, 'round_off' => 'none']);

    expect($b['discount_amount'])->toBe(110.0)            // 100 item discount + 10% of the remaining 100
        ->and($b['taxable_total'])->toBe(90.0)
        ->and($b['grand_total'])->toBe(94.5);
});

it('handles tax-free items and fractional quantities', function () {
    $b = calcBill([calcLine(0.5, 300, []), calcLine(1.25, 80)], ['round_off' => 'none']);

    expect($b['sub_total'])->toBe(250.0)
        ->and($b['tax_total'])->toBe(5.0)
        ->and($b['tax_breakdown'])->toHaveCount(2)
        ->and($b['grand_total'])->toBe(255.0);
});

it('can skip rounding', function () {
    expect(calcBill([calcLine(1, 99.99)], ['round_off' => 'none'])['grand_total'])->toBe(104.99)
        ->and(calcBill([calcLine(1, 99.99)], ['round_off' => 'none'])['round_off'])->toBe(0.0);
});

it('returns zeros for an empty bill', function () {
    expect(calcBill([]))->toMatchArray(['sub_total' => 0.0, 'tax_total' => 0.0, 'grand_total' => 0.0, 'tax_breakdown' => []]);
});
