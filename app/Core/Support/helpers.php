<?php

if (! function_exists('rupees')) {
    /** Format an amount as rupees, with the minus sign before the symbol: −₹0.26 (not ₹-0.26). */
    function rupees(float|int|string|null $amount, int $decimals = 2): string
    {
        $amount = (float) $amount;

        return ($amount < 0 ? '−' : '').'₹'.number_format(abs($amount), $decimals);
    }
}
