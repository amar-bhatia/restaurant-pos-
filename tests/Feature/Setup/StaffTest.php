<?php

use App\Core\Models\AuditLog;
use App\Core\Models\Role;
use App\Models\User;

beforeEach(function () {
    [$this->tenant, $this->outlet, $this->owner] = signInToOutlet('Owner');
});

function roleId(string $name): string
{
    return Role::where('name', $name)->value('id');
}

function staffPayload(array $overrides = []): array
{
    return $overrides + ['name' => 'Ravi Kumar', 'username' => 'ravi', 'password' => 'secret123', 'role_id' => roleId('Captain'), 'is_active' => 1];
}

it('lists staff and opens the add form', function () {
    $this->get(route('setup.staff.index'))->assertOk()->assertSee($this->owner->name)->assertSee('You');
    $this->get(route('setup.staff.create'))->assertOk()->assertSee('Captain');
});

it('adds a staff member who can then sign in', function () {
    $this->post(route('setup.staff.store'), staffPayload(['phone' => '9876543210', 'outlet_id' => $this->outlet->id]))
        ->assertRedirect(route('setup.staff.index'))->assertSessionHasNoErrors();

    $ravi = User::where('username', 'ravi')->sole();
    expect($ravi->tenant_id)->toBe($this->tenant->id)
        ->and($ravi->role->name)->toBe('Captain')
        ->and($ravi->outlet_id)->toBe($this->outlet->id)
        ->and(AuditLog::where('event', 'staff.created')->exists())->toBeTrue();

    auth()->logout();
    $this->post('/login', ['login' => 'ravi', 'password' => 'secret123'])->assertRedirect(route('captain'));
});

it('checks the new staff details', function () {
    makeUser($this->tenant, 'Cashier', ['username' => 'meera', 'email' => 'meera@example.com']);

    $this->post(route('setup.staff.store'), staffPayload(['username' => 'MEERA']))->assertSessionHasErrors('username');
    $this->post(route('setup.staff.store'), staffPayload(['username' => 'has space']))->assertSessionHasErrors('username');
    $this->post(route('setup.staff.store'), staffPayload(['email' => 'meera@example.com']))->assertSessionHasErrors('email');
    $this->post(route('setup.staff.store'), staffPayload(['password' => '123']))->assertSessionHasErrors('password');
    $this->post(route('setup.staff.store'), staffPayload(['role_id' => (string) str()->ulid()]))->assertSessionHasErrors('role_id');
    expect(User::where('name', 'Ravi Kumar')->exists())->toBeFalse();
});

it('edits staff, keeping the password unless a new one is given', function () {
    $ravi = makeUser($this->tenant, 'Captain', ['username' => 'ravi']);
    $hash = $ravi->password;

    $this->put(route('setup.staff.update', $ravi), staffPayload(['name' => 'Ravi K', 'password' => '', 'role_id' => roleId('Cashier')]))->assertSessionHasNoErrors();
    expect($ravi->fresh())->name->toBe('Ravi K')->and($ravi->fresh()->role->name)->toBe('Cashier')->and($ravi->fresh()->password)->toBe($hash);

    $this->put(route('setup.staff.update', $ravi), staffPayload(['password' => 'newsecret1']));
    auth()->logout();
    $this->post('/login', ['login' => 'ravi', 'password' => 'newsecret1'])->assertRedirect();
    $this->assertAuthenticated();
});

it('signs out someone who is deactivated while using the app', function () {
    $ravi = makeUser($this->tenant, 'Cashier', ['username' => 'ravi']);
    $this->actingAs($ravi)->get(route('dashboard'))->assertOk();

    $ravi->update(['is_active' => false]);

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('removes staff but keeps their past orders readable', function () {
    $ravi = makeUser($this->tenant, 'Captain', ['username' => 'ravi']);

    $this->delete(route('setup.staff.destroy', $ravi))->assertSessionHas('success');

    expect(User::find($ravi->id))->toBeNull()->and(User::withTrashed()->find($ravi->id))->not->toBeNull();
    // The username stays reserved, so it cannot clash with the old row.
    $this->post(route('setup.staff.store'), staffPayload())->assertSessionHasErrors('username');
});

it('protects you and the last owner', function () {
    $this->delete(route('setup.staff.destroy', $this->owner))->assertSessionHas('error');
    $this->put(route('setup.staff.update', $this->owner), staffPayload(['name' => 'Me', 'username' => $this->owner->username, 'is_active' => 0, 'role_id' => roleId('Owner')]))
        ->assertSessionHasErrors();
    $this->put(route('setup.staff.update', $this->owner), staffPayload(['name' => 'Me', 'username' => $this->owner->username, 'role_id' => roleId('Cashier')]))
        ->assertSessionHasErrors('role_id');
    expect($this->owner->fresh()->is_active)->toBeTrue()->and($this->owner->fresh()->role->name)->toBe('Owner');

    // With a second owner, the first can step down.
    makeUser($this->tenant, 'Owner');
    $this->put(route('setup.staff.update', $this->owner), staffPayload(['name' => 'Me', 'username' => $this->owner->username, 'role_id' => roleId('Cashier')]))
        ->assertSessionHasNoErrors();
});

it('keeps each restaurant\'s staff separate', function () {
    [$other] = makeTenant('Other Brand');
    $theirs = makeUser($other, 'Owner', ['username' => 'theirs']);

    $this->get(route('setup.staff.index'))->assertDontSee('theirs');
    $this->get(route('setup.staff.edit', $theirs->id))->assertNotFound();
    $this->delete(route('setup.staff.destroy', $theirs->id))->assertNotFound();
    // Roles of another restaurant cannot be used either.
    $this->post(route('setup.staff.store'), staffPayload(['role_id' => Role::withoutGlobalScopes()->where('tenant_id', $other->id)->where('name', 'Owner')->value('id')]))
        ->assertSessionHasErrors('role_id');
});

it('stops people handing out more access than they have', function () {
    $manager = makeUser($this->tenant, 'Manager');
    $manager->role->update(['permissions' => [...$manager->role->permissions, 'staff.manage']]);
    $this->actingAs($manager);

    $roles = $this->get(route('setup.staff.create'))->assertOk()->viewData('roles');
    expect($roles->values()->all())->toContain('Cashier')->not->toContain('Owner');

    $this->post(route('setup.staff.store'), staffPayload(['role_id' => roleId('Owner')]))->assertSessionHasErrors('role_id');
    $this->get(route('setup.staff.edit', $this->owner))->assertForbidden();
    $this->delete(route('setup.staff.destroy', $this->owner))->assertForbidden();
});

it('keeps staff pages for people who may manage staff', function () {
    $this->actingAs(makeUser($this->tenant, 'Cashier'));

    $this->get(route('setup.staff.index'))->assertForbidden();
    $this->get(route('setup.roles.index'))->assertForbidden();
});

it('creates custom roles with chosen permissions', function () {
    $this->get(route('setup.roles.index'))->assertOk()->assertSee('Everything');
    $this->get(route('setup.roles.create'))->assertOk()->assertSee('Give discounts');

    $this->post(route('setup.roles.store'), ['name' => 'Supervisor', 'permissions' => ['billing.create', 'billing.discount', 'reports.view']])
        ->assertRedirect(route('setup.roles.index'));

    $role = Role::where('name', 'Supervisor')->sole();
    expect($role->is_system)->toBeFalse()->and($role->allows('billing.discount'))->toBeTrue()->and($role->allows('billing.cancel'))->toBeFalse();

    $this->put(route('setup.roles.update', $role), ['name' => 'Supervisor', 'permissions' => ['billing.create']]);
    expect($role->fresh()->permissions)->toBe(['billing.create']);

    // Staff in the role get exactly those permissions.
    $user = makeUser($this->tenant, 'Captain');
    $user->update(['role_id' => $role->id]);
    expect($user->fresh()->hasPermission('billing.create'))->toBeTrue()->and($user->fresh()->hasPermission('billing.discount'))->toBeFalse();
});

it('validates roles and refuses unknown permissions', function () {
    $this->post(route('setup.roles.store'), ['name' => 'Captain', 'permissions' => []])->assertSessionHasErrors('name');
    $this->post(route('setup.roles.store'), ['name' => 'Hacker', 'permissions' => ['*']])->assertSessionHasErrors('permissions.0');
    $this->post(route('setup.roles.store'), ['name' => 'Hacker', 'permissions' => ['made.up']])->assertSessionHasErrors('permissions.0');
});

it('protects the owner role and roles in use', function () {
    $owner = Role::where('name', 'Owner')->sole();
    $this->get(route('setup.roles.edit', $owner))->assertForbidden();
    $this->put(route('setup.roles.update', $owner), ['name' => 'Owner', 'permissions' => []])->assertForbidden();

    $this->delete(route('setup.roles.destroy', Role::where('name', 'Captain')->sole()))->assertSessionHas('error');   // built in

    $custom = Role::create(['name' => 'Supervisor', 'permissions' => ['billing.create']]);
    $user = makeUser($this->tenant, 'Captain');
    $user->update(['role_id' => $custom->id]);
    $this->delete(route('setup.roles.destroy', $custom))->assertSessionHas('error');
    expect($custom->fresh())->not->toBeNull();

    $user->update(['role_id' => roleId('Captain')]);
    $this->delete(route('setup.roles.destroy', $custom))->assertSessionHas('success');
});

it('only lets people give permissions they hold themselves', function () {
    $supervisor = Role::create(['name' => 'Supervisor', 'permissions' => ['staff.manage', 'billing.create']]);
    $user = makeUser($this->tenant, 'Captain');
    $user->update(['role_id' => $supervisor->id]);
    $this->actingAs($user->fresh());

    $this->post(route('setup.roles.store'), ['name' => 'Sneaky', 'permissions' => ['billing.cancel']])->assertSessionHasErrors('permissions');
    $this->post(route('setup.roles.store'), ['name' => 'Fine', 'permissions' => ['billing.create']])->assertSessionHasNoErrors();

    // Editing a role that holds permissions they lack leaves those alone.
    $mixed = Role::create(['name' => 'Mixed', 'permissions' => ['billing.create', 'billing.cancel']]);
    $this->put(route('setup.roles.update', $mixed), ['name' => 'Mixed', 'permissions' => []]);
    expect($mixed->fresh()->permissions)->toBe(['billing.cancel']);
});
