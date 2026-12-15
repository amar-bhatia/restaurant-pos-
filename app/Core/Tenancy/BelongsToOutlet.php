<?php

namespace App\Core\Tenancy;

use App\Core\Models\Outlet;
use App\Core\Support\CurrentContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For outlet-level rows (orders, tables, stock…). Stamps outlet_id on create; adds a forOutlet() scope.
 * Not a global scope: HQ users legitimately query across outlets.
 */
trait BelongsToOutlet
{
    use BelongsToTenant;

    public static function bootBelongsToOutlet(): void
    {
        static::creating(function ($model) {
            $context = app(CurrentContext::class);

            if (empty($model->outlet_id) && $context->outletId) {
                $model->outlet_id = $context->outletId;
            }
        });
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function scopeForOutlet(Builder $query, ?string $outletId = null): Builder
    {
        return $query->where($this->qualifyColumn('outlet_id'), $outletId ?? app(CurrentContext::class)->outletId);
    }
}
