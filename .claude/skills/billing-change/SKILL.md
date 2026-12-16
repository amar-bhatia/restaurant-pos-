---
name: billing-change
description: Safely change anything that affects orders, KOTs, bills, GST/tax maths, discounts, payments, bill/KOT/order numbering, the business day and day-end report, or printing in the Restaurant POS app. Use before editing OrderService, BillCalculator, LineBuilder, QuoteService, BusinessDayService, Sequence, TicketBuilder/TicketSpool, OrderController or billing.js.
---

# Change the billing core

This is the money path. Read `.claude/docs/domain.md` fully first, then the code you will touch. The suites that guard it:
`tests/Unit/BillCalculatorTest.php` (13 maths cases), `tests/Feature/Billing/OrderFlowTest.php`, `DayEndAndPrintingTest.php`, `CaptainTest.php`.

## Where each concern lives (change it there only)
| Concern | Single owner |
|---|---|
| Totals, tax, discount spread, service charge, round-off | `BillCalculator` (pure; add a unit test first) |
| What a line costs and which taxes/station it carries | `LineBuilder` (server prices; snapshots on `order_items`) |
| Status rules, KOTs, bill number, payments, cancel/merge/move/reopen | `OrderService` |
| Live preview of unsaved items | `QuoteService` (must call the same builder + calculator) |
| Numbers | `Sequence` (+ `Sequence::financialYear`) |
| Business day, expected cash, Z report | `BusinessDayService` |
| Ticket text | `TicketBuilder` → `Document` (text, ESC/POS and HTML all come from one `Document`) |
| Which printer gets what, and the fallback | `TicketSpool` |
| HTTP, permission gates, transaction + print-after-commit | `OrderController` (`respond()` flushes the spool) |

## Invariants (do not weaken; each has a test)
1. Prices/taxes come from the server; the request carries ids and quantities only.
2. Totals are computed in one place; the quote equals the saved bill (`it('quotes the same totals…')`).
3. Sent lines are immutable except cancellation (with reason + cancel KOT); settled orders are immutable; one running order per table.
4. Payments must equal the balance exactly; change is derived from `tendered`; Due needs rights and customer details.
5. Bill numbers: gap-free per outlet per financial year, assigned once, kept on reopen. KOT/order numbers per outlet per business date.
6. The whole action is one transaction; tickets print **after** commit; a dead printer never blocks billing (browser fallback).
7. Sensitive actions are audited; permissions are checked server-side (the screen hiding a button is not security).
8. The day cannot close with running orders; the closed summary is frozen.

## Procedure
1. **Write the failing test first** (unit test for maths; feature test through `placeOrder()`/the endpoints for flow). Use odd amounts, inclusive and exclusive tax, a discount, service charge, and a complimentary line.
2. Make the change in the owning class. If you add a field to an order or line, remember the snapshot columns, `PosData::order()`, the ticket, the order detail view, the day-end `summary()` and the demo seeder.
3. Check the **other consumers** of anything you changed: `QuoteService`, `PosData`, `TicketBuilder::bill`, `orders/show.blade.php`, `DayController`, `billing.js`.
4. If a rule is visible to staff, update the manual (`update-manual` skill) and the wording of any `BillingException` message (plain language, written for a cashier).
5. Run `php vendor/bin/pint` and `php vendor/bin/pest`. Then run `billing-review`.

## Traps seen before
- A bulk `->update()` / `updateQuietly` skips model events (audit, timestamps); update rows through models.
- `withoutGlobalScopes()` brings soft-deleted rows back; use `withoutGlobalScope(TenantScope::class)`.
- Printing inside the transaction or via a queue: don't. Collect in `TicketSpool`, flush in `respond()`.
- The test helper functions `line()`, `placeOrder()`, `printedOn()` live in `BillingTestCase.php`; don't redeclare them in another test file.
- Money in JS is display only. Server rounds with `round($x, 2)`; compare in tests with strings like `'180.00'` or floats via `toBe(263.0)`.
- Times: tickets use the outlet timezone, admin pages the app timezone (UTC): see known issue C1 before adding time displays.
