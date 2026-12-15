<?php

namespace App\Core\Database;

use App\Core\Models\Role;
use App\Core\Models\Tenant;

/** Built-in roles every new tenant starts with. Owners can edit or add their own. */
class DefaultRoles
{
    public const ROLES = [
        'Owner' => ['*'],
        'Manager' => [
            'billing.*', 'kot.*', 'kds.view', 'tables.manage', 'reservations.manage', 'cash.*',
            'menu.view', 'menu.availability', 'inventory.*', 'customers.*', 'online.manage', 'reports.*',
        ],
        'Cashier' => [
            'billing.create', 'billing.settle', 'billing.discount', 'billing.reprint', 'kot.create',
            'tables.manage', 'cash.shift', 'cash.inout', 'menu.view', 'menu.availability',
            'customers.view', 'online.manage',
        ],
        'Captain' => ['billing.create', 'kot.create', 'menu.view', 'customers.view'],
        'Kitchen' => ['kds.view', 'menu.availability'],
    ];

    /** The permission keys a built-in role starts with ('*' for everything). */
    public static function permissionsFor(string $name): array
    {
        $patterns = self::ROLES[$name];

        if (in_array('*', $patterns, true)) {
            return ['*'];
        }

        return collect(config('permissions'))->flatMap(fn ($group) => array_keys($group))
            ->filter(fn ($key) => collect($patterns)->contains(fn ($p) => fnmatch($p, $key)))->values()->all();
    }

    public static function createFor(Tenant $tenant): void
    {
        foreach (array_keys(self::ROLES) as $name) {
            Role::withoutGlobalScopes()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => $name],
                ['permissions' => self::permissionsFor($name), 'is_system' => true],
            );
        }
    }
}
