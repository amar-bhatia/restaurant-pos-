<?php

namespace App\Core\Tenancy;

use App\Core\Database\DefaultRoles;
use App\Core\Models\Outlet;
use App\Core\Models\Tenant;
use App\Core\Support\CurrentContext;

/**
 * Starter data for a new restaurant. Modules add steps from their service providers.
 * Steps must be idempotent: `pos:provision` can re-run them for existing restaurants.
 */
class TenantProvisioner
{
    /** @var array<int, callable(Tenant, ?Outlet): void> */
    protected static array $steps = [];

    public static function register(callable $step): void
    {
        static::$steps[] = $step;
    }

    public static function provision(Tenant $tenant, ?Outlet $outlet = null): void
    {
        app(CurrentContext::class)->actingAs($tenant->id, $outlet?->id, function () use ($tenant, $outlet) {
            DefaultRoles::createFor($tenant);

            foreach (static::$steps as $step) {
                $step($tenant, $outlet);
            }
        });
    }
}
