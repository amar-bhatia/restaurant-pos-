<?php

namespace Modules\Billing\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Gap-free running numbers per outlet (bill, KOT and order numbers).
 */
class Sequence
{
    public function next(string $key): int
    {
        return DB::transaction(function () use ($key) {
            $current = DB::table('number_sequences')->where('key', $key)->lockForUpdate()->value('value');

            if ($current === null) {
                DB::table('number_sequences')->insert(['key' => $key, 'value' => 1, 'created_at' => now(), 'updated_at' => now()]);

                return 1;
            }

            DB::table('number_sequences')->where('key', $key)->update(['value' => $current + 1, 'updated_at' => now()]);

            return $current + 1;
        });
    }

    /** Indian financial year label for a date: 2026-12-16 → "2026-27" (April to March). */
    public static function financialYear(CarbonInterface $date): string
    {
        $start = $date->month >= 4 ? $date->year : $date->year - 1;

        return $start.'-'.substr((string) ($start + 1), -2);
    }
}
