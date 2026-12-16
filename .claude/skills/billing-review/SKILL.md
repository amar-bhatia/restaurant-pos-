---
name: billing-review
description: Review checklist for changes to the Restaurant POS codebase: tenant and outlet isolation, route permissions, soft-delete leaks, money/tax maths, order lifecycle rules, printing after commit, audit logging, tests and the manual. Use before committing or when asked to review a diff, branch or file in this repo.
---

# Review a change

1. Get the diff: `git diff` (unstaged) / `git diff --staged` / `git diff main...HEAD`.
2. For each changed file read the whole function, not only the hunk. Copied logic is common (the three modules share patterns), so `grep` for siblings of anything you flag.
3. Go through the checklist. Report only real problems, each with `file:line`, a concrete failure scenario and a suggested fix. Separate **new** problems from pre-existing ones
   (`.claude/docs/known-issues.md`; don't re-report those unless the diff makes them worse).

## Checklist

**Tenant and outlet isolation**
- [ ] Every id taken from a request is validated with `Rule::exists(...)->where('tenant_id', …)->whereNull('deleted_at')` (or resolved through a tenant-scoped model).
- [ ] Outlet rows are checked against `CurrentContext::outletId` (`forOutlet()` or an explicit `abort_unless`).
- [ ] No `withoutGlobalScopes()` on soft-deleting models; bypasses use `withoutGlobalScope(TenantScope::class)` and still respect `deleted_at`.
- [ ] `tenant_id`/`outlet_id` never come from request input (guarded in models; check `fill`/`create` calls with request data).
- [ ] New route-bound models resolve after `ResolveContext` (middleware order in `bootstrap/app.php` untouched).

**Permissions**
- [ ] New routes sit in a group with `can:<key>`; finer actions call `Gate::authorize`. Keys exist in `config/permissions.php` (and `DefaultRoles` if built in).
- [ ] Staff/role changes respect `canGrant` (nobody grants or manages more than they hold) and the last-owner / self protections.
- [ ] State changes are non-GET; CSRF intact (the billing JS sends `X-CSRF-TOKEN`).

**Money and orders**
- [ ] No price, tax or total accepted from the request; `LineBuilder` supplies them; maths only in `BillCalculator`.
- [ ] Discount → service charge → tax order unchanged (`domain.md`), rounded with `round(…, 2)`; quote == bill still holds.
- [ ] Status rules intact: sent lines only cancel (reason + cancel KOT), settled orders immutable, one running order per table, payments equal the balance, Due needs rights.
- [ ] Numbering untouched or still gap-free and per outlet / financial year / business date.
- [ ] Multi-row writes are inside one `DB::transaction`; rows changed through models (events), not bulk updates, where audit/timestamps matter.

**Printing**
- [ ] Nothing prints inside a transaction; tickets go through `TicketSpool` and are flushed in `respond()`.
- [ ] A printer failure can't fail the request (3 s timeout, browser fallback, `print_errors`).
- [ ] New ticket text is ASCII-safe for ESC/POS (see known issue P1) and fits 32/48 columns.

**Data safety and output**
- [ ] No request data concatenated into raw SQL; `orderBy` columns whitelisted.
- [ ] Blade output escaped (`{{ }}`); money shown with `rupees()`; no secrets, `.env` values or leftover `dd()/dump()/console.log`.
- [ ] Sensitive actions call `Audit::log`.
- [ ] Soft-deleted names/usernames can't collide with the database unique indexes (`UniqueName::includingDeleted()` where needed).
- [ ] No new queue, websocket, scheduler or daemon (owner decision).

**Mechanics**
- [ ] Tests added or updated (happy path, permission, tenant isolation, validation) and `php vendor/bin/pest` passes; `php vendor/bin/pint` clean.
- [ ] Migration present for schema changes (InnoDB, `tenantKeys`), `docs/database.md` updated; migrations not run on the user's DB without asking.
- [ ] Manual updated if a screen or flow changed (`resources/views/help/index.blade.php`, screenshots via `npm run docs`).
- [ ] No unrelated refactors mixed in; style matches the surrounding file.

## Output
A short list ordered by severity: **Blocker** (wrong money, cross-restaurant access, data loss, permission bypass), **Should fix**, **Nit**. If nothing is wrong, say so plainly and name what you checked.
