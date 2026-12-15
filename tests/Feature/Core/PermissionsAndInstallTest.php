<?php

use App\Core\Models\Outlet;
use App\Core\Models\Role;
use App\Core\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('sets up a restaurant, outlet, default roles and owner with pos:install', function () {
    $this->artisan('pos:install', [
        '--restaurant' => 'Spice Route', '--outlet' => 'Bandra', '--code' => 'bdr',
        '--owner' => 'Asha', '--email' => 'asha@example.com', '--password' => 'secret123', '--pin' => '4321',
    ])->assertSuccessful();

    $tenant = Tenant::sole();
    $owner = User::sole();

    expect(Outlet::sole()->code)->toBe('BDR')
        ->and(Role::withoutGlobalScopes()->pluck('name')->sort()->values()->all())
        ->toBe(['Captain', 'Cashier', 'Kitchen', 'Manager', 'Owner'])
        ->and($owner->role->name)->toBe('Owner')
        ->and($owner->checkPin('4321'))->toBeTrue()
        ->and($owner->checkPin('0000'))->toBeFalse()
        ->and($owner->tenant_id)->toBe($tenant->id);
});

it('checks role permissions through the Gate', function () {
    $this->artisan('pos:install', [
        '--restaurant' => 'Spice Route', '--outlet' => 'Main', '--code' => 'MAIN',
        '--owner' => 'Asha', '--email' => 'asha@example.com', '--password' => 'secret123', '--pin' => '1111',
    ]);

    $role = fn ($name) => Role::withoutGlobalScopes()->where('name', $name)->value('id');
    $captain = User::create(['tenant_id' => Tenant::sole()->id, 'role_id' => $role('Captain'), 'name' => 'Ravi', 'password' => 'x']);
    $manager = User::create(['tenant_id' => Tenant::sole()->id, 'role_id' => $role('Manager'), 'name' => 'Meera', 'password' => 'x']);

    expect(Gate::forUser($captain)->allows('kot.create'))->toBeTrue()
        ->and(Gate::forUser($captain)->allows('billing.cancel'))->toBeFalse()
        ->and(Gate::forUser($manager)->allows('billing.cancel'))->toBeTrue()
        ->and(Gate::forUser($manager)->allows('staff.manage'))->toBeFalse()
        ->and(Gate::forUser(User::firstWhere('name', 'Asha'))->allows('staff.manage'))->toBeTrue();
});
