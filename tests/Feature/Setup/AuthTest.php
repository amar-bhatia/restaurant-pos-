<?php

use App\Core\Models\Outlet;
use Modules\Setup\Models\Area;

beforeEach(function () {
    [$this->tenant, $this->outlet] = makeTenant();
    $this->user = makeUser($this->tenant, 'Cashier', ['username' => 'ravi', 'email' => 'ravi@example.com']);
});

it('sends guests to the login page', function () {
    $this->get('/')->assertRedirect('/login');
    $this->get('/login')->assertOk()->assertSee('Email or username');
});

it('signs in with username or email', function (string $login) {
    $this->post('/login', ['login' => $login, 'password' => 'secret123'])->assertRedirect('/');
    $this->assertAuthenticatedAs($this->user);
})->with(['ravi', 'ravi@example.com']);

it('rejects a wrong password', function () {
    $this->post('/login', ['login' => 'ravi', 'password' => 'nope'])->assertSessionHasErrors('login');
    $this->assertGuest();
});

it('rejects inactive staff', function () {
    $this->user->update(['is_active' => false]);

    $this->post('/login', ['login' => 'ravi', 'password' => 'secret123'])->assertSessionHasErrors('login');
});

it('keeps each restaurant\'s staff inside their own restaurant', function () {
    [$other, $otherOutlet] = makeTenant('Other Brand');
    (new Area)->forceFill(['tenant_id' => $other->id, 'outlet_id' => $otherOutlet->id, 'name' => 'Their Rooftop'])->save();
    makeUser($other, 'Owner', ['username' => 'theirs']);

    $this->post('/login', ['login' => 'theirs', 'password' => 'secret123'])->assertRedirect('/');
    $this->get(route('setup.areas.index'))->assertOk()->assertSee('Their Rooftop')->assertSee($otherOutlet->name);

    $this->post('/logout');
    $this->post('/login', ['login' => 'ravi', 'password' => 'secret123']);
    $this->get('/')->assertOk()->assertSee($this->outlet->name)->assertDontSee('Other Brand');
});

it('lets owners covering several outlets switch between them', function () {
    $second = Outlet::create(['tenant_id' => $this->tenant->id, 'name' => 'Spice Route Mall', 'code' => 'MALL']);
    $owner = makeUser($this->tenant, 'Owner');

    $this->actingAs($owner)->post(route('outlet.switch'), ['outlet_id' => $second->id])->assertSessionHas('success');
    $this->get('/')->assertSee('Spice Route Mall');

    // Staff tied to one outlet cannot switch.
    $this->user->update(['outlet_id' => $this->outlet->id]);
    $this->actingAs($this->user->fresh());
    $this->post(route('outlet.switch'), ['outlet_id' => $second->id])->assertForbidden();
});

it('shows the dashboard once signed in', function () {
    $this->actingAs($this->user)->get('/')->assertOk()->assertSee('Setup checklist')->assertSee($this->outlet->name);
});
