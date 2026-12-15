<?php

namespace App\Core\Tenancy;

use App\Core\Models\Tenant;
use App\Core\Support\CurrentContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Scopes queries to the current tenant and stamps tenant_id on create.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function ($model) {
            $context = app(CurrentContext::class);

            if (empty($model->tenant_id) && $context->hasTenant()) {
                $model->tenant_id = $context->tenantId;
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
