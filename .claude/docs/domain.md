# Domain rules

Read this before changing orders, bills, payments, numbering, the day end or printing. Every rule here is covered by tests in
`tests/Unit/BillCalculatorTest.php` and `tests/Feature/Billing/*`; keep them green and extend them.

## Vocabulary (kept close to Petpooja's)
Restaurant (tenant) → **Outlet** → **Areas** (Main Hall, AC Hall…) → **Tables**. **Stations** (Kitchen, Bar, Tandoor) decide which
printer gets a KOT. **KOT** = kitchen order ticket. **Captain** = waiter. **Day end** = closing the business day. Order types:
`dine_in`, `pickup`, `delivery`.

## Menu
- `Item` has a base `price`, `tax_group_id`, `station_id`, `food_type` (veg/non_veg/egg), `short_code` (unique per tenant).
- **Variations** (Half/Full): each has its own price; when an item has variations the item's own price is the lowest variation price and a
  variation is mandatory when ordering.
- **Add-on groups** (min/max to pick; 0 max = unlimited) are linked to items through `item_addon_groups`; add-ons add to the unit price.
- **Special prices** (`item_prices`): override by variation, area and/or order type (outlet is derived from the area). `PriceResolver`
  picks the most specific match: area (4) > order type (2) > outlet (1); otherwise variation price, otherwise item price.
  The billing screen repeats this rule in JS (`priceFor`) for display only; the server's answer is the truth.
- **Tax groups**: JSON `components` such as `[{"name":"CGST","rate":2.5},{"name":"SGST","rate":2.5}]`. Defaults GST 5%, GST 18%, No Tax.
- Out of stock is per outlet (`item_outlet_status`); an inactive item or inactive category is hidden from billing.

## Order lifecycle (`OrderService`)
```
open ──addLines──▶ OPEN ──sendKot──▶ (lines get kot_id) ──bill──▶ BILLED ──settle──▶ SETTLED
                     │ ▲                                  │
                     │ └────────── reopen ────────────────┘   (needs billing.modify_printed; bill number kept)
                     └──cancel──▶ CANCELLED (any running state)
```
- One running (open/billed) order per table. Pick up/delivery orders have no table.
- `addLines` only while OPEN. New lines are unsent until `sendKot`, which makes **one KOT per station** (lines without a station group together).
- Sent lines can only be cancelled: `cancelLine` raises `cancelled_quantity`, creates a **cancellation KOT** with a reason, recalculates.
  Unsent lines are simply removed. `setComplimentary` bills a line at zero but keeps its value in `complimentary_total`.
- `bill()` sends any unsent items first, assigns `bill_no` once (kept on reopen), status → BILLED. `settle()` bills if needed, then requires
  payments to equal the balance exactly (cash may carry `tendered`; change = tendered − amount). **Due** needs the `billing.due` right and customer
  name + phone.
- `cancel()` cancels everything; items already in the kitchen get cancellation KOTs; a reason is required once a KOT exists or the bill was printed.
- `moveTable` (free table, same outlet) and `merge` (source lines/KOTs move to the target; source becomes CANCELLED "Merged into …"). Both need `tables.manage`.
- Discounts: percent or amount on the whole bill, reason required, audited. Staff without `billing.discount_unlimited` are capped at the outlet's
  `max_discount_percent` (default 10).

## Money (`BillCalculator`) — the only place totals are computed
1. line = quantity × unit price (complimentary → 0); item discount % optional.
2. **Bill discount is spread over the lines pro rata** (the last discounted line absorbs rounding) because GST applies to the discounted value.
3. Taxable value = discounted value, or for **tax-inclusive** menus the value with tax taken out (`/ (1 + rate/100)`).
4. **Service charge** = % of taxable value, taxed at the same rates as the food it is charged on.
5. Tax per component (CGST/SGST…), grouped by name+rate into `tax_breakdown`. Inclusive menus add only the tax on service charge on top.
6. Round-off to the nearest rupee (`round_off = nearest`) or none. `grand_total = before-rounding + round_off`.
Outputs: `sub_total`, `discount_amount`, `service_charge_amount`, `tax_total`, `tax_breakdown`, `round_off`, `grand_total`, per-line `taxable_amount`/`tax_amount`.
`OrderService::recalculate` persists them; the order snapshot keeps `prices_include_tax` and `service_charge_percent` from when it was opened.

## Numbering (`Sequence`, table `number_sequences`)
- **Bill number**: per outlet **per Indian financial year** (April–March), key `bill:{outlet}:{2026-27}`; optional outlet prefix (`bill_prefix`, e.g. `SRB/`);
  max 16 characters (GST rule). Gap-free because the increment shares the billing transaction.
- **Order number** and **KOT number**: per outlet per business date (restart daily).

## Business day (`BusinessDayService`)
Opens with the first order after the previous day closed (its `business_date` is the outlet's local date at that moment), stays open past midnight
until `close()`. Close is refused while any order is OPEN/BILLED. `summary()` = settled orders only: gross, discounts, service charge, taxes by name,
round-off, net, totals by payment method and order type, cash sales, cash in/out/expenses, **expected cash = opening + cash sales + cash in − cash out/expenses**.
`close()` freezes the summary (with counted cash from note denominations and the difference) into `business_days.summary` and audits it.

## Roles and permissions
Defaults (`DefaultRoles`): **Owner** `*`; **Manager** billing.*, kot.*, cash.*, tables, availability, inventory/customers/reports (no menu.manage, settings, staff);
**Cashier** create/settle/discount/reprint, kot.create, tables, shift + cash in/out, availability; **Captain** create + kot.create + menu.view; **Kitchen** kds.view + availability.
A user may be redirected by capability: `!can('billing.settle') && can('kot.create')` ⇒ the phone screen. Keys without a feature yet
(`inventory.*`, `customers.*`, `reports.*`, `online.manage`, `kds.view`, `reservations.manage`) are reserved for later milestones.

## Printing rules
- KOT → printers whose `station_ids` include the KOT's station; bill → printers with `prints_bills`; copies per printer; paper 80 mm (48 cols) or 58 mm (32).
- Bill layout: "TAX INVOICE" when the outlet has a GSTIN (else "BILL"), GSTIN/FSSAI, bill no, table, captain, item rows, sub total, discount, service charge,
  each tax component, round-off, TOTAL, payments (with tendered/change), footer. Reprints are marked `(DUPLICATE)` and audited.
- Failure policy: never block billing; unreachable printer → warning + browser ticket (`print_url`).
