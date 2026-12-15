<?php

namespace Modules\Billing\Services;

/**
 * Works out every amount on a bill. Pure: arrays in, arrays out, no database.
 *
 * Order of operations (Indian GST practice):
 *  1. line value = quantity × unit price (complimentary lines bill at zero)
 *  2. item discount (% on the line), then bill discount spread over lines in proportion to their value,
 *     because GST is charged on the value after discount
 *  3. taxable value: the discounted value, or for tax-inclusive menus the value with tax taken out
 *  4. service charge = % of the taxable value; it is taxed at the same rates as the food it is charged on
 *  5. taxes per component (CGST, SGST…), then round off the grand total
 *
 * Input line: ['quantity' => 2, 'unit_price' => 150, 'discount_percent' => 0, 'is_complimentary' => false,
 *              'taxes' => [['name' => 'CGST', 'rate' => 2.5], ['name' => 'SGST', 'rate' => 2.5]]]
 * Options: prices_include_tax (bool), discount_type ('percent'|'amount'|null), discount_value,
 *          service_charge_percent, round_off ('nearest'|'none')
 */
class BillCalculator
{
    public function calculate(array $lines, array $options = []): array
    {
        $inclusive = (bool) ($options['prices_include_tax'] ?? false);
        $scPercent = (float) ($options['service_charge_percent'] ?? 0);

        // 1–2a. Line values and item discounts.
        $rows = [];
        foreach (array_values($lines) as $i => $line) {
            $gross = round((float) $line['quantity'] * (float) $line['unit_price'], 2);
            $billable = ! empty($line['is_complimentary']) ? 0.0 : $gross;
            $itemDiscount = round($billable * (float) ($line['discount_percent'] ?? 0) / 100, 2);

            $rows[$i] = [
                'gross' => $gross,
                'billable' => $billable,
                'item_discount' => $itemDiscount,
                'net' => $billable - $itemDiscount,
                'taxes' => $line['taxes'] ?? [],
                'rate' => array_sum(array_map(fn ($t) => (float) $t['rate'], $line['taxes'] ?? [])),
            ];
        }

        // 2b. Bill discount, spread pro rata; the last discounted line absorbs rounding so parts add up exactly.
        $base = array_sum(array_column($rows, 'net'));
        $billDiscount = match ($options['discount_type'] ?? null) {
            'percent' => round($base * min(100, (float) ($options['discount_value'] ?? 0)) / 100, 2),
            'amount' => round(min($base, (float) ($options['discount_value'] ?? 0)), 2),
            default => 0.0,
        };

        $remaining = $billDiscount;
        $lastIndex = array_key_last(array_filter($rows, fn ($r) => $r['net'] > 0));
        foreach ($rows as $i => &$row) {
            $share = $base > 0 ? round($billDiscount * $row['net'] / $base, 2) : 0.0;
            $share = $i === $lastIndex ? $remaining : min($share, $remaining);
            $remaining = round($remaining - $share, 2);

            $row['after'] = $row['net'] - $share;                  // what the customer pays for the line
            $row['taxable'] = $inclusive ? $row['after'] / (1 + $row['rate'] / 100) : $row['after'];
            $row['service'] = $row['taxable'] * $scPercent / 100;
        }
        unset($row);

        // 3–4. Taxes per component, on the line's taxable value plus its share of service charge.
        $components = [];
        $serviceTax = 0.0;
        foreach ($rows as &$row) {
            $row['tax'] = 0.0;
            foreach ($row['taxes'] as $tax) {
                $amount = ($row['taxable'] + $row['service']) * (float) $tax['rate'] / 100;
                $key = $tax['name'].'@'.$tax['rate'];
                $components[$key] ??= ['name' => $tax['name'], 'rate' => (float) $tax['rate'], 'taxable' => 0.0, 'amount' => 0.0];
                $components[$key]['amount'] += $amount;
                $components[$key]['taxable'] += $row['taxable'] + $row['service'];
                $row['tax'] += $amount;
                $serviceTax += $row['service'] * (float) $tax['rate'] / 100;
            }
        }
        unset($row);

        $breakdown = array_values(array_map(fn ($c) => [
            'name' => $c['name'],
            'rate' => $c['rate'],
            'taxable' => round($c['taxable'], 2),
            'amount' => round($c['amount'], 2),
        ], $components));

        $taxTotal = round(array_sum(array_column($breakdown, 'amount')), 2);
        $serviceCharge = round(array_sum(array_column($rows, 'service')), 2);
        $itemsValue = array_sum(array_column($rows, 'after'));

        // Inclusive menus already contain the food's tax; only the tax on service charge is added on top.
        $beforeRounding = round($inclusive
            ? $itemsValue + $serviceCharge + $serviceTax
            : $itemsValue + $serviceCharge + $taxTotal, 2);

        $roundOff = ($options['round_off'] ?? 'nearest') === 'nearest'
            ? round(round($beforeRounding) - $beforeRounding, 2)
            : 0.0;

        return [
            'lines' => array_map(fn ($r) => [
                'line_total' => $r['gross'],
                'taxable_amount' => round($r['taxable'], 2),
                'tax_amount' => round($r['tax'], 2),
            ], $rows),
            'sub_total' => round(array_sum(array_column($rows, 'billable')), 2),
            'complimentary_total' => round(array_sum(array_column($rows, 'gross')) - array_sum(array_column($rows, 'billable')), 2),
            'discount_amount' => round(array_sum(array_column($rows, 'item_discount')) + $billDiscount, 2),
            'taxable_total' => round(array_sum(array_column($rows, 'taxable')) + $serviceCharge, 2),
            'service_charge_amount' => $serviceCharge,
            'tax_breakdown' => $breakdown,
            'tax_total' => $taxTotal,
            'round_off' => $roundOff,
            'grand_total' => round($beforeRounding + $roundOff, 2),
        ];
    }
}
