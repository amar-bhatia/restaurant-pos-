# Known issues (verified 2026-12-16)

Each item was confirmed by reading the code or running it. Line numbers drift, so re-check before acting. **Don't fix these opportunistically inside
unrelated tasks**: mention them and ask, because several change behaviour or stored data. Remove an entry once it's fixed.

## Correctness and data

| # | Issue | Where | Impact / notes |
|---|---|---|---|
| C1 | **Timezone mismatch.** `config/app.php` timezone is `UTC`, but tickets and business dates use the outlet's timezone (`Asia/Kolkata`). Times shown on admin pages (Orders, order detail, day end "opened at", cash entries) are UTC, i.e. 5½ h behind India | `config/app.php`, Blade `->format('h:i A')` | Staff see wrong clock times. Cleanest fix: set the app timezone to the outlet's (`APP_TIMEZONE=Asia/Kolkata`), **but** that reinterprets already stored timestamps (+5:30): migrate or accept for demo data only. Ask first |
| C2 | **No row lock on settle/bill/cancel.** Two devices acting on the same order at the same instant can both pass `ensureRunning()` before either writes (duplicate payment, double bill number attempt). Low probability, real consequence | `OrderService::settle/bill/cancel` | Fix: `Order::lockForUpdate()->find()` inside the transaction and re-check status |
| C3 | **Deleting an area/table with a running order** is allowed. The order loses its tile on the floor (floor only lists active tables), so it can only be found via Orders | `AreaController::destroy`, `TableController::destroy` | Block deletion while a running order uses the table |
| C4 | The billing screen's open order is a local copy; if another device changes it, the next action fails with a server message (rules are enforced server-side) but the screen doesn't refresh itself | `billing.js` | Acceptable; a manual "refresh" is the workaround |
| C5 | Menu-import preview files (`storage/app/imports/<tenant>/<ulid>.json`) are never deleted when the user abandons the preview | `MenuImportController` | Small disk leak; add a schedule/cleanup |
| C6 | Per-line `taxable_amount`/`tax_amount` are rounded independently of the per-component `tax_breakdown`, so the sum of the line columns can differ from `tax_total` by a paisa | `BillCalculator` | The bill, day-end report and GST totals use `tax_breakdown`/`tax_total`; the line columns are informational. Don't build GST reports by summing the line columns |

## Printing

| # | Issue | Notes |
|---|---|---|
| P1 | **Non-Latin text (Hindi, Marathi…) prints garbled on thermal printers.** `EscposRenderer` sends ASCII (`₹`→`Rs `, dashes simplified); no code-page or bitmap rendering | Item names should be English/Latin on KOTs; browser print handles Unicode |
| P2 | Network printing needs the **server to reach the printer's LAN IP**. A cloud-hosted server cannot, so only browser print works there | By design; document for hosting choices |
| P3 | The browser print tab is opened with `window.open` after an async request; strict pop-up blockers (Safari/iOS) may block it | Manual tells users to allow pop-ups. A print button in the toast would be more robust |
| P4 | `kots.status` (default `pending`) is never advanced; it was reserved for a kitchen display that was declined. `kots.printed_at` is set only when a network printer took the KOT | Ignore `status`; `printed_at` stays null for KOTs printed from the browser |

## Leftovers from removed features (safe cleanup candidates, ask first)

- **Laravel Sanctum** is installed and `User` uses `HasApiTokens`; `config/sanctum.php` and the `personal_access_tokens` table exist but nothing authenticates with tokens (they were for edge↔cloud sync).
- Default Laravel queue/cache tables (`jobs`, `job_batches`, `failed_jobs`, `cache`) exist; `QUEUE_CONNECTION=sync`, so they stay empty.
- `users.pin` (hashed) is stored for POS PIN login that was never built; the staff form doesn't set it.
- Permission keys with no feature yet: `inventory.*`, `customers.*`, `reports.*`, `online.manage`, `kds.view`, `reservations.manage` (they show in the role editor).
- The original plan file mentions Reverb, an edge installer and sync; those parts are obsolete.

## Process / environment

- Tests run on SQLite; always sanity-check raw queries, collation-dependent logic and locking on MariaDB (see `database.md`).
- The root `CLAUDE.md`/`AGENTS.md` (Laravel starter notes) tell agents to install Laravel Boost; that was never installed and isn't needed. `.claude/CLAUDE.md` is the project guide.
- Nothing is rate-limited except login; the app assumes a trusted network or an https reverse proxy in front of it.
- No LICENSE file yet (AGPL-3.0 is the intended licence).

## Fixed (kept for context)
Sync/offline code removed (2026-12-15); `withoutGlobalScopes()` leaking soft-deleted users/roles/printers (fixed with `TenantScope`-only bypass); `public/help/` shadowing the `/help` route (images now in `public/manual-img/`); negative money printed as `₹-0.26` (use `rupees()`).
