<?php

namespace App\Core\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A physical restaurant location. */
class Outlet extends Model
{
    use BelongsToTenant, HasUlids, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'is_active' => 'boolean'];
    }

    /** Bill and billing settings stored in outlets.settings, with their defaults. */
    public const DEFAULT_SETTINGS = [
        'bill_header' => null,
        'bill_footer' => 'Thank you! Visit again.',
        'show_fssai_on_bill' => true,
        'prices_include_tax' => false,
        'service_charge_percent' => 0,
        'service_charge_order_types' => ['dine_in'],
        'round_off' => 'nearest',      // none | nearest (rupee)
        'default_order_type' => 'dine_in',
        'max_discount_percent' => 10,    // staff without "discount above limit" permission
        'bill_prefix' => null,           // e.g. "BDR/" → BDR/1, BDR/2 … (bill numbers restart each financial year)
    ];

    public function setting(string $key): mixed
    {
        return ($this->settings ?? [])[$key] ?? self::DEFAULT_SETTINGS[$key] ?? null;
    }
}
