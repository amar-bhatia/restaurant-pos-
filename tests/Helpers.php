<?php

use App\Core\Models\Outlet;
use App\Core\Models\Role;
use App\Core\Models\Tenant;
use App\Core\Support\CurrentContext;
use App\Core\Tenancy\TenantProvisioner;
use App\Models\User;

/** A tenant with one or more outlets and its starter data (roles, tax groups, stations). */
function makeTenant(string $name = 'Spice Route', array $outletCodes = ['MAIN']): array
{
    $tenant = Tenant::create(['name' => $name, 'slug' => str($name)->slug().'-'.str()->random(4)]);

    $outlets = array_map(
        fn ($code) => Outlet::create(['tenant_id' => $tenant->id, 'name' => "{$name} {$code}", 'code' => $code]),
        $outletCodes,
    );

    TenantProvisioner::provision($tenant, $outlets[0]);

    return [$tenant, ...$outlets];
}

/** Staff member of a tenant with the given built-in role. */
function makeUser(Tenant $tenant, string $role = 'Owner', array $attributes = []): User
{
    return User::create($attributes + [
        'tenant_id' => $tenant->id,
        'role_id' => Role::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('name', $role)->value('id'),
        'name' => "{$role} User",
        'username' => strtolower($role).'-'.str()->random(4),
        'email' => strtolower($role).'-'.str()->random(6).'@example.com',
        'password' => 'secret123',
        'pin' => '1234',
        'is_active' => true,
    ]);
}

/**
 * A fresh restaurant, signed in as a user with the given role, working at its first outlet.
 *
 * @return array{0: Tenant, 1: Outlet, 2: User}
 */
function signInToOutlet(string $role = 'Owner'): array
{
    [$tenant, $outlet] = makeTenant();
    app(CurrentContext::class)->set($tenant->id, $outlet->id);

    $user = makeUser($tenant, $role);
    test()->actingAs($user)->withSession(['outlet_id' => $outlet->id]);

    return [$tenant, $outlet, $user];
}
