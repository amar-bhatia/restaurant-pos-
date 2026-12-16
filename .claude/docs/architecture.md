# Architecture

## Request lifecycle

```
public/index.php
  → routes/web.php  and  Modules/*/routes/web.php   (module routes are loaded by each module's RouteServiceProvider
                                                    with middleware ['web', 'auth'])
  → middleware: web group … → ResolveContext → SubstituteBindings → can:<permission> (route middleware)
  → controller (thin)  →  Service (OrderService, BusinessDayService…)  →  Eloquent models
  → Blade view  OR  JSON (the billing screens talk to /pos/* endpoints with fetch)
```

`ResolveContext` (`app/Core/Http/Middleware/ResolveContext.php`) is the heart of tenancy. For a signed-in user it:
1. signs out accounts that were deactivated while signed in,
2. sets `CurrentContext` (tenant id from `users.tenant_id`; outlet id from `users.outlet_id`, or the session's
   `outlet_id` for staff who cover all outlets, falling back to the tenant's first outlet),
3. shares `currentTenant`, `currentOutlet`, `switchableOutlets` with every view.

It is prepended before `SubstituteBindings` in `bootstrap/app.php`, so `{order}`, `{area}`, `{staff}`… are resolved with the
tenant scope already applied. `redirectGuestsTo('/login')` handles unauthenticated users.

## Modules (`Modules/`, `nwidart/laravel-modules`, all enabled in `modules_statuses.json`)

| Module | Owns | Main classes |
|---|---|---|
| `Setup` | Outlet details & settings, areas, tables, stations, printers, tax groups, **staff, roles** | `OutletController`, `AreaController`, `TableController`, `StationController`, `PrinterController`, `TaxGroupController`, `StaffController`, `RoleController` |
| `Menu` | Categories, items, variations, add-on groups, special prices, Excel import/export | `ItemController`, `CategoryController`, `AddonGroupController`, `MenuImportController`, `ItemSaver`, `MenuImporter`, `PriceResolver` |
| `Billing` | Orders, KOTs, payments, bills, business days, cash entries, day end, printing, billing screen | `PosController`, `OrderController`, `OrderHistoryController`, `DayController`, `OrderService`, `BillCalculator`, `TicketSpool` |

Module classes use namespace `Modules\<Name>\…` (PSR-4 `app/` → `Modules\<Name>\`). Views are namespaced (`view('billing::pos.screen')`).
Each module's service provider registers its morph-map aliases (short names stored in `audit_logs.subject_type`) and
Billing registers the per-request `TicketSpool` (`scoped`).

`app/Core` is shared: `Tenancy/` (traits + scope + `TenantProvisioner`), `Models/` (Tenant, Outlet, Role, AuditLog), `Support/`
(`CurrentContext`, `Audit`, `helpers.php` → `rupees()`), `Console/` (`pos:install`, `pos:provision`), `Validation/UniqueName`,
`Database/DefaultRoles`. `App\Models\User` is the staff model.

## Tenancy and auth

- **Tenant** = a restaurant/brand. **Outlet** = a location. Staff belong to a tenant, optionally to one outlet
  (`outlet_id` null = all outlets, with an outlet switcher in the top bar).
- `Gate::before` in `CoreServiceProvider` maps any ability containing a dot (`billing.settle`) to `User::hasPermission()`,
  so `can:billing.settle`, `@can('menu.manage')` and `Gate::authorize(...)` all work. Roles store a flat list of keys
  (`*` = everything). Platform admins have `tenant_id = null`; the app does not create any.
- Login (`Auth/LoginController`) accepts username **or** email + password across tenants, requires `is_active`, and sends
  captains (can take orders, cannot settle) to `/captain`, everyone else to the dashboard. Throttled to 10/min.
- Audit: `Audit::log($event, $subject, $reason, $properties)` writes `audit_logs` (user, outlet, event, JSON details).

## Billing flow (what happens on a click)

```
billing.js  save('kot'|'bill'|'settle')  → POST /pos/orders[/{order}/(kot|bill|settle)]
OrderController
  Gate::authorize(...) → validate (ids/quantities only) →
  DB::transaction {
     OrderService::open / updateDetails / addLines     (LineBuilder prices & snapshots lines)
     OrderService::sendKot / bill / settle             (KOTs per station, bill number, payments)
       └─ recalculate() → BillCalculator
       └─ TicketSpool::kot()/bill()  (only collects tickets)
  }
  respond(): TicketSpool::flush()  (after commit) → network printers, else returns print_url for the browser
  → JSON { order, print_url, print_errors }
```

- `QuoteService` previews totals for items not yet saved using the same `LineBuilder` + `BillCalculator` (`POST /pos/quote`).
- `PosData` shapes JSON for the screen: `catalog()` (menu, loaded once), `floor()` (areas/tables/running orders,
  polled every 10 s), `order()`, `config()` (outlet settings + the user's permissions).
- `BusinessDayService` opens a day with the first order and keeps it until `close()`; `summary()` feeds the day-end page and report.
- `Sequence` gives gap-free numbers per outlet from `number_sequences` (row-locked inside the caller's transaction).

## Printing

`TicketBuilder` lays out KOTs/bills as a printer-independent `Document` (columns 48 for 80 mm, 32 for 58 mm). Two renderers:
`EscposRenderer` (network `NetworkPrintConnector` with a 3 s timeout, or `WindowsPrintConnector`) and `Document::toHtml()` for
the browser (`GET /billing/orders/{order}/print`, `billing::receipts.print`, 80 mm, auto-prints). `TicketSpool::flush()` returns which
tickets no printer took; the controller turns those into `print_url`; `billing.js::handlePrint` opens it. Routing: a KOT goes to
printers whose `station_ids` contain the KOT's station (stations-less KOTs go to bill printers); bills go to printers with `prints_bills`.
ESC/POS text is ASCII-only (`₹` → `Rs `); see known issues for non-Latin names.

## Front end

- One Vite entry `resources/js/app.js` (Bootstrap CSS/JS, Bootstrap Icons, Alpine, `posScreen` component, service-worker registration).
  Styles in `resources/css/app.css` (admin layout, billing screen `.pos-*`, phone screen `.cap-*`, manual `.help-*`).
- Admin pages: Blade + Bootstrap + small Alpine snippets. Shared components: `x-layouts.app` (props `title`, `help` anchor),
  `x-layouts.guest`, `x-page-header`, `x-form.{input,select,check,textarea}`, `x-delete-button` (uses `data-confirm`), `x-food-mark`,
  `x-empty-state`, `x-help.{shot,tip}`.
- Billing screen (`pos/screen.blade.php`) and phone screen (`pos/captain.blade.php`) share one Alpine component, `posScreen`
  (`resources/js/pos/billing.js`), initialised from `PosController::screen()` (catalog, floor, config, route URLs). The cart of
  unsent lines lives in the browser; everything else is server state. Keyboard: `/`, Enter, F2 KOT, F3 Bill, F4 Settle, F6, F7, F8, Esc.
- PWA: manifest + service worker (`public/sw.js`: caches `/build/*` and icons, shows `offline.html` when a page load fails; **never**
  caches pages or API calls). Registered only in secure contexts (https or localhost).

## Configuration

`config/pos.php` holds only the GST state-code list. Outlet-level settings live in `outlets.settings` (JSON) with defaults in
`Outlet::DEFAULT_SETTINGS` (read with `$outlet->setting('key')`): bill header/footer, FSSAI on bill, prices include tax, service charge %
and order types, round-off, default order type, discount limit, bill prefix. `QUEUE_CONNECTION=sync` (nothing is queued).
