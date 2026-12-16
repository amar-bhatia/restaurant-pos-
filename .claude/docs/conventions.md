# Conventions and templates

Copy the closest existing feature rather than inventing a new shape. Good references: simple CRUD → `Modules/Setup/.../StationController` + `views/stations`;
CRUD with a child list → `Menu/.../AddonGroupController`; guarded staff-style CRUD → `Setup/.../StaffController`; JSON billing action → `Billing/.../OrderController`.

## Model
```php
namespace Modules\Menu\Models;

use App\Core\Tenancy\BelongsToTenant;           // BelongsToOutlet when the row belongs to an outlet (it includes BelongsToTenant)
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Thing extends Model
{
    use BelongsToTenant, HasUlids, SoftDeletes;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array { return ['is_active' => 'boolean', 'price' => 'decimal:2']; }
}
```
Outlet rows: `Thing::forOutlet()->…` and always check `$thing->outlet_id === app(CurrentContext::class)->outletId` before touching a bound model.

## Migration (module: `Modules/<M>/database/migrations/YYYY_MM_DD_HHMMSS_create_x_tables.php`)
```php
Schema::create('things', function (Blueprint $table) {
    $table->tenantKeys(outlet: true);          // id (ULID), tenant_id, outlet_id, timestamps, soft deletes
    $table->ulid('area_id')->index();
    $table->string('name', 60);
    $table->decimal('price', 10, 2)->default(0);
    $table->boolean('is_active')->default(true);
});
```
No foreign-key constraints are used anywhere (soft deletes + ULIDs); keep integrity in the services/validation.

## Controller (thin) and validation
```php
public function store(Request $request): RedirectResponse
{
    $tenantId = $request->user()->tenant_id;
    $data = $request->validate([
        'name' => ['required', 'string', 'max:60', (new UniqueName('things'))->ignore($thing?->id)],   // add ->perOutlet() for outlet rows
        'category_id' => ['required', Rule::exists('menu_categories', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
        'is_active' => ['boolean'],
    ]);
    Thing::create($data);
    return redirect()->route('x.things.index')->with('success', 'Thing added.');
}
```
Flash keys used by the layout: `success`, `error`, `warning`. Reject another tenant's records with `->where('tenant_id', …)` in `Rule::exists`; reject
route-bound rows of another outlet with `abort_unless($row->outlet_id === $context->outletId, 404)`. Destructive rules (in use, last owner, built in) return
`back()->with('error', …)`, not exceptions. Sensitive changes call `Audit::log(...)`.

## Routes (`Modules/<M>/routes/web.php`; the provider already adds `web` + `auth`)
```php
Route::prefix('setup')->name('setup.')->middleware('can:settings.manage')->group(function () {
    Route::resource('things', ThingController::class)->except('show');   // names: setup.things.index …
});
```
State changes are POST/PUT/PATCH/DELETE only (CSRF is on). JSON endpoints for the screens live under `/pos/*` and return `{ order, print_url, print_errors }`.

## Views
```blade
<x-layouts.app title="Things" help="setup">                {{-- help = anchor in the manual: start|setup|menu|billing|captain|printing|orders|dayend|staff|faq --}}
    <x-page-header title="Things" subtitle="…"><a class="btn btn-sm btn-primary" href="{{ route('setup.things.create') }}">Add</a></x-page-header>
    <form method="POST" action="…">@csrf
        <x-form.input name="name" label="Name" :value="$thing->name" required />
        <x-form.select name="category_id" label="Category" :options="$categories" :value="$thing->category_id" placeholder="Select" />
        <x-form.check name="is_active" label="Active" :checked="$thing->is_active ?? true" />
    </form>
    <x-delete-button :action="route('setup.things.destroy', $thing)" confirm="Delete {{ $thing->name }}?" />
</x-layouts.app>
```
Add the sidebar entry in `resources/views/components/layouts/app.blade.php` (`$nav`, with its permission key). Show money with `rupees($x)` (negative-safe), not
`'₹'.number_format()`. Escape everything with `{{ }}`; the only `{!! !!}` are `Document::toHtml()` (already escaped) and manual icons.

## Add a permission / an outlet setting
- Permission: add to `config/permissions.php` (group → key → label), then to the right roles in `DefaultRoles::ROLES` (existing restaurants keep their saved
  roles — tell the owner to tick it under People → Roles, or add a migration), then guard the route/action, then the manual's role table updates itself.
- Outlet setting: default in `Outlet::DEFAULT_SETTINGS`, field in `Setup/.../OutletController::update` (validate **and cast to the real type** before saving),
  input in `setup::outlet.edit`, read with `$outlet->setting('key')`.

## Alpine / JS
Admin forms use inline `x-data` (see `items/form.blade.php`: variations/prices rows). The billing screens use the shared `posScreen` component; add behaviour there, keep
server calls going through `this.api()` / `this.run()` (busy flag + error toast), and show server messages as they are (they are written for staff). Rebuild with `npm run build`.

## Tests (Pest, in-memory SQLite)
```php
beforeEach(function () {
    [$this->tenant, $this->outlet, $this->user] = signInToOutlet('Owner');      // tests/Helpers.php: tenant + outlet + starter data + signed-in user
    $this->printer = fakePrinting();                                           // billing tests: records tickets instead of opening sockets
    $this->f = billingFixture();                                               // areas, tables, menu, stations, printers
});
it('does the thing', function () {
    placeOrder(['table_id' => $this->f['t1']->id, 'lines' => [line($this->f['naan'], 2)]])->assertCreated();
    expect(printedOn($this->f['kitchenPrinter']->id, 'kot'))->toBe(1);
});
```
Helpers: `makeTenant()`, `makeUser($tenant, 'Captain')`, `signInToOutlet($role)`, `billingFixture()`, `placeOrder()`, `line()`, `fakePrinting($offlineNames)`, `printedOn()`.
Cover: the happy path, the permission check (`->assertForbidden()` for a lower role), another restaurant's id (`->assertNotFound()`), and validation failures.
Don't create global test functions with common names (`line`, `bill`) in more than one file: Pest loads them together and fatals on redeclare (this has happened).

## Style
Laravel Pint defaults (`php vendor/bin/pint`). Services hold rules, controllers translate HTTP; no business logic in Blade. Plain language in user-facing messages
(they appear on the cashier's screen). Comments explain *why* (a rule, a trap), not what.
