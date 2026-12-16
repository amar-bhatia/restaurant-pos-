# Restaurant POS — project memory

A free, open-source restaurant POS for Indian restaurants: tables, orders, KOTs, GST bills, split payments,
menu, staff, day end. It is meant to be a drop-in alternative to Petpooja, so **screens, terms and flows
should feel familiar to Petpooja users** (KOT, Captain, Day End, Areas…). Copy workflows, never Petpooja's
name, logo, icons, screenshots or code. Product name is not chosen yet (the placeholder is "Restaurant POS").

**This is billing software: a wrong total, a lost bill or a leak between restaurants is a production incident.**
Prefer correctness over cleverness. Read `.claude/docs/domain.md` before touching orders, bills or the day end.

## What it is (and deliberately is not)
- A **pure web app + PWA on one Laravel server** that every device opens in a browser. Multi-tenant (several
  restaurants on one server); each restaurant has outlets.
- **No** offline/edge-cloud sync, **no** queue workers, **no** websockets/Reverb, **no** background daemons.
  The owner removed all of it ("no reverb or queue or anything complex"). The billing screen polls; printing
  happens inside the request. Don't reintroduce any of it.
- **Keep it basic.** The owner declined split bill, kitchen display, reservations and extras that staff can do by
  hand (a printed KOT carried to the cook is fine). Before building automation, ask.

## Stack
- PHP 8.3+ (WAMP runs 8.5), **Laravel 13**, Blade, **Bootstrap 5.3 + Bootstrap Icons + Alpine.js** built by Vite
  (everything bundled locally, no CDN, no web fonts), MariaDB 11.4 (WAMP, **port 3307**, database `restaurant_pos`).
- Packages: `nwidart/laravel-modules` (feature modules), `maatwebsite/excel` (menu import/export),
  `mike42/escpos-php` (thermal printers), Pest (tests), Pint (format), `puppeteer-core` (manual screenshots only).
- Tests run on **in-memory SQLite**; the app runs on MariaDB. They differ (collation, `lockForUpdate`, JSON):
  see `docs/database.md`.

## Where things live
| What | Where |
|---|---|
| Feature modules | `Modules/{Setup,Menu,Billing}/` — `app/{Models,Http/Controllers,Services,Support,Printing,Enums,Providers}`, `routes/web.php`, `resources/views` (view namespaces `setup::`, `menu::`, `billing::`), `database/migrations` |
| Core (tenancy, roles, audit, install) | `app/Core/` (`Tenancy/`, `Models/`, `Support/`, `Console/`, `Validation/UniqueName.php`, `Database/DefaultRoles.php`) |
| Money maths (pure, no DB) | `Modules/Billing/app/Services/BillCalculator.php` |
| Order lifecycle | `Modules/Billing/app/Services/OrderService.php` (+ `LineBuilder`, `QuoteService`, `BusinessDayService`, `Sequence`, `PosData`) |
| Printing | `Modules/Billing/app/Printing/` (`TicketBuilder`, `Document`, `EscposRenderer`, `TicketSpool`) |
| Permission keys | `config/permissions.php` (+ default roles in `app/Core/Database/DefaultRoles.php`) |
| Layouts / shared Blade | `resources/views/components/{layouts,form,help}`, `resources/views/partials/pwa-head.blade.php` |
| Billing screen JS | `resources/js/pos/billing.js` (Alpine `posScreen`), views `Modules/Billing/resources/views/pos/{screen,captain}.blade.php` |
| Routes | `routes/web.php` (auth, login, help, dashboard) + each module's `routes/web.php` |
| Context middleware | `app/Core/Http/Middleware/ResolveContext.php`, registered in `bootstrap/app.php` |
| PWA | `public/{manifest.webmanifest,sw.js,offline.html,icons/}` |
| User manual | `resources/views/help/index.blade.php`, screenshots `public/manual-img/`, PDF `docs/restaurant-pos-manual.pdf`, generator `docs/capture.mjs` |
| Demo data | `database/seeders/DemoDataSeeder.php` |
| Tests | `tests/{Unit,Feature}`, shared helpers `tests/Helpers.php` and `tests/Feature/Billing/BillingTestCase.php` |

## Rules that must never be broken
1. **Tenant and outlet scoping.** Models use `BelongsToTenant` (global scope on `tenant_id`) or `BelongsToOutlet`
   (stamps `outlet_id`, adds `forOutlet()`; **not** a global scope). The tenant/outlet come from the signed-in user
   via `CurrentContext`, never from request input. Validate every id from a request with
   `Rule::exists(...)->where('tenant_id', …)->whereNull('deleted_at')` and check `outlet_id === context->outletId` before
   acting on an outlet row. To bypass tenancy use `withoutGlobalScope(TenantScope::class)`; **never `withoutGlobalScopes()`**
   on soft-deleting models (it also drops the soft-delete filter and brings deleted rows back).
2. **Route-model binding must stay tenant-scoped.** `ResolveContext` runs before `SubstituteBindings`
   (`bootstrap/app.php`). Don't reorder it, or `{order}`/`{area}` lookups can cross restaurants.
3. **Permissions on every route and action.** Route groups carry `can:<key>`; actions that need a finer right call
   `Gate::authorize('<key>')`. Keys live in `config/permissions.php`; a new key goes there and into `DefaultRoles`.
   Nobody may grant more than they hold (`User::canGrant`) or manage someone with more access.
4. **The server prices everything.** The billing screens send item ids, variations, add-ons and quantities only.
   `LineBuilder` looks up price, name and taxes and **snapshots** them on `order_items`. Never accept a price, tax or
   total from the request, and never let a menu edit change an existing order.
5. **One place for money maths:** `BillCalculator` (pure). `OrderService::recalculate` and `QuoteService` both call it,
   so the live preview equals the bill. Don't re-implement totals in JS (`money()` is display only), views or reports.
   Amounts are `DECIMAL(12,2)`; round with `round($x, 2)` at amounts, never earlier.
6. **Order rules live in `OrderService`**, controllers stay thin. Broken rules throw `BillingException` (renders as
   422 JSON or a flash message). Sent lines are immutable (cancel only, with a reason and a cancellation KOT); settled
   orders are immutable.
7. **Atomic, then print.** Each billing action runs in one `DB::transaction`; `OrderController::respond()` prints via
   `TicketSpool::flush()` **after** commit. Never print inside a transaction. A printer that is off must not block billing
   (3 s timeout, then the ticket opens in the browser). Don't add queues to "fix" printing.
8. **Audit sensitive actions** with `Audit::log()`: discounts, cancellations, reopen, reprint, complimentary, staff/role
   changes, day close.
9. **Soft deletes everywhere.** Case-insensitive name uniqueness uses `App\Core\Validation\UniqueName`
   (`->includingDeleted()` where the database unique index also covers deleted rows, e.g. usernames, role names).
10. **Schema changes are migrations** in the owning module (`$table->tenantKeys(outlet: true)` for tenant tables, ULID
    keys), plus an update to `docs/database.md` and, if it affects screens, `DemoDataSeeder`. MariaDB tables must be
    InnoDB (`config/database.php` forces it; WAMP defaults to MyISAM). Don't run destructive DB commands
    (`migrate:fresh`, `db:wipe`, DML) on the local MariaDB without asking; read-only `SELECT`/`SHOW` is fine.
11. **Never commit `.env`; never print secrets.** Demo credentials live only in `DemoDataSeeder` and the manual.
12. **The manual must stay true.** If a screen's fields, buttons or flow change, update `help/index.blade.php` and rerun
    `npm run docs` (see `docs/manual.md`). Don't create a `public/` folder named like a route (`help`, `pos`, `billing`,
    `menu`, `setup`, `captain`): the web server serves the folder instead of the app (this already bit once).

## Reference docs (read the one you need before working in that area)
- `.claude/docs/architecture.md` — request lifecycle, modules, tenancy/auth, billing flow, printing path, front end, PWA
- `.claude/docs/domain.md` — business rules: order lifecycle, GST maths, numbering, business day, roles, printing
- `.claude/docs/database.md` — every table, conventions, MariaDB vs SQLite, how to inspect the schema
- `.claude/docs/conventions.md` — copy-paste templates: model, migration, controller, routes, view, Pest test, Alpine
- `.claude/docs/manual.md` — the user manual and how its screenshots/PDF are produced
- `.claude/docs/known-issues.md` — verified gaps and leftovers (check before "fixing" odd code)

## Skills (in `.claude/skills/`)
- `laravel-module-feature` — add a page, CRUD or endpoint end to end in this codebase's style
- `billing-change` — change orders, bills, payments, numbering, day end or printing safely
- `billing-review` — pre-commit review checklist (tenancy, permissions, money, printing, tests)
- `db-schema` — look up real tables/columns (MariaDB or the SQLite demo) read-only
- `update-manual` — keep the in-app manual and its screenshots in step with the UI

## Commands
```bash
php vendor/bin/pest                       # all tests (in-memory SQLite, ~1 min). One file: php vendor/bin/pest tests/Feature/Billing
php vendor/bin/pint                       # format (run before finishing)
php artisan route:list --except-vendor    # routes
php artisan serve                         # http://127.0.0.1:8000 (needs WAMP's MariaDB running)
npm run build                             # compile CSS/JS (needed after editing resources/js or resources/css)
npm run docs                              # regenerate manual screenshots + PDF (own throwaway DB, needs Chrome/Edge)
php artisan pos:install                   # create a restaurant, first outlet and owner login
php artisan db:seed --class=DemoDataSeeder   # demo restaurant (scratch DB only: it adds a second restaurant)
# Read-only schema lookup against WAMP's MariaDB
"/d/apps/wamp64/bin/mariadb/mariadb11.4.9/bin/mariadb.exe" -h 127.0.0.1 -P 3307 -u root restaurant_pos -e "SHOW TABLES"
```

## Working style for this repo
- Match the surrounding style. Fix a bug in the smallest place; list related occurrences and ask before sweeping changes.
- Add or extend a **Pest test** for every behaviour change; the full suite must pass. Money, permissions and tenant
  isolation each deserve a test (see existing ones for the pattern).
- Windows + WAMP: very long shell commands fail on Windows; write a script file instead. If every page returns a 500,
  WAMP's MariaDB (port 3307) is probably stopped. `php -S` needs its working directory set to `public/`.
- Commit and push only when asked, and end commit messages with the co-author trailer the session specifies.
- The root `CLAUDE.md`/`AGENTS.md` are Laravel's starter bootstrap notes (they ask for Laravel Boost). This `.claude/CLAUDE.md`
  is the real project guide.
