---
name: laravel-module-feature
description: Add a new page, CRUD screen, list, export or JSON endpoint to the Restaurant POS Laravel app, following its module, tenancy, permission, Blade and Pest conventions. Use when asked to build or extend a feature, screen, setting or report in this repo (not for changing how orders/bills are calculated; use billing-change for that).
---

# Add a feature to this app

Read first: `.claude/docs/conventions.md` (templates) and `.claude/docs/architecture.md` (tenancy, modules).
If the feature touches orders, bills, payments, numbering, the day end or printing, also follow the `billing-change` skill.

## 1. Locate
- Pick the owning module in `Modules/` (`Setup` = outlet configuration and people, `Menu` = what is sold, `Billing` = what happens at the counter). Create a new module only for a
  genuinely new area: `php artisan module:make Name`, then strip the generated scaffolding like the existing modules (no `package.json`, `vite.config.js`, `assets/`, API routes;
  a `RouteServiceProvider` that loads `routes/web.php` with `['web','auth']`) and register morph-map aliases in its provider.
- Find the closest existing feature and mirror it (references at the top of `conventions.md`).
- **Check the owner's scope rules** (`.claude/CLAUDE.md` > "What it is"): no queues, websockets, sync, daemons; keep it basic. If the feature automates something staff can do by hand, ask first.

## 2. Data
- New table/column → a migration in the module (`$table->tenantKeys(outlet: true|false)`, ULIDs, soft deletes), a model with `BelongsToTenant`/`BelongsToOutlet`, and an entry in `.claude/docs/database.md`.
  Never run it on the user's MariaDB without being asked; tests use SQLite and run migrations themselves.
- New setting → `Outlet::DEFAULT_SETTINGS` + `OutletController` validation **and type-casting** + `setup::outlet.edit`.

## 3. Build (in this order)
1. **Permission**: reuse a key from `config/permissions.php` or add one (+ `DefaultRoles`).
2. **Model/Service**: rules in a service class if there is more than a trivial CRUD rule.
3. **Controller**: tenant/outlet scoped lookups only; every id from the request validated with `Rule::exists(...)->where('tenant_id', …)->whereNull('deleted_at')`; outlet rows checked against
   `CurrentContext::outletId`; destructive rules return `back()->with('error', …)`; sensitive changes call `Audit::log`.
4. **Routes** in the module's `routes/web.php`, inside a group with `->middleware('can:<key>')`. State changes are POST/PUT/PATCH/DELETE.
5. **Views** with `<x-layouts.app title="…" help="…">`, the `x-form.*` components, `x-empty-state` for empty lists, `rupees()` for money. Add the sidebar link in `components/layouts/app.blade.php` with its permission key.
6. **Billing-screen changes** go in `resources/js/pos/billing.js` + `pos/screen.blade.php` (and `captain.blade.php` if waiters need it). `npm run build`.
7. **Manual**: update the matching section of `resources/views/help/index.blade.php` (see the `update-manual` skill).

## 4. Test (always)
Add Pest tests next to the module's others (`tests/Feature/<Module>/`): happy path, validation errors, **permission** (a lower role gets 403), **tenant isolation** (another restaurant's id gets 404 / is rejected),
and for billing screens the JSON shape. Use the helpers in `tests/Helpers.php` / `BillingTestCase.php`.

```bash
php vendor/bin/pint
php vendor/bin/pest            # whole suite must pass
php artisan route:list --except-vendor | grep <slug>
npm run build                   # only if CSS/JS changed
```
Then ask the user to click through it (or drive it yourself) at `http://127.0.0.1:8000` (needs WAMP's MariaDB running; every page 500 = database is down).

## 5. Report
List files changed, any migration the user must run (`php artisan migrate`), the manual sections updated, and anything from `.claude/docs/known-issues.md` you noticed nearby but did not touch.
