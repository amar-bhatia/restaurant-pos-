# Database

One database, **`restaurant_pos`** on WAMP's MariaDB 11.4 (`127.0.0.1:3307`, user `root`, no password). Tests use in-memory SQLite.
Every table uses **ULID string primary keys** and soft deletes unless noted. Money is `DECIMAL(12,2)` (`10,2` for menu prices); quantities `DECIMAL(10,3)`.

## Conventions
- Tenant tables are created with the macro **`$table->tenantKeys(outlet: true|false)`** (defined in `CoreServiceProvider`): `id` (ULID, primary),
  `tenant_id` (indexed), `outlet_id` (indexed, only with `outlet: true`), `timestamps()`, `softDeletes()`.
- Models: `HasUlids`, `SoftDeletes`, `BelongsToTenant` (global scope) or `BelongsToOutlet`, `$guarded = ['id','tenant_id']`.
- JSON columns hold structured values with fixed shapes (listed below). Cast them to `array` in the model.
- **Engine:** WAMP's MariaDB defaults to MyISAM, which rejects our indexes and has no transactions. `config/database.php` sets `'engine' => env('DB_ENGINE','InnoDB')`.
  Never remove it. Check with `SELECT engine, COUNT(*) FROM information_schema.tables WHERE table_schema='restaurant_pos' GROUP BY engine`.
- Migrations live in the owning module's `database/migrations/` (Setup, Menu, Billing) or the root `database/migrations/` (users, core, sessions, cache, jobs,
  Sanctum tokens, the `remove_offline_sync` cleanup). Names are timestamped; module migrations are auto-loaded by `nwidart/laravel-modules`.

## MariaDB vs the test database (SQLite)
| Difference | Consequence |
|---|---|
| MariaDB string comparison is case-insensitive, SQLite is not | Use `UniqueName` (lower-cases both sides) for uniqueness validation so tests and production agree |
| Database unique indexes include soft-deleted rows | Validate against deleted rows too (`UniqueName::includingDeleted()`): users `(tenant_id, username)`, `users.email`, roles `(tenant_id, name)` |
| `lockForUpdate()` is a no-op on SQLite | `Sequence::next()` is only really race-safe on MariaDB; test concurrency by reasoning, not by test |
| Decimals come back as strings on both, floats in JSON casts | Cast with `(float)` before maths; compare money in tests with `toBe('180.00')` strings or `(float)` |
| FK/engine/collation errors only show up on MariaDB | After a schema change, run the migration on a scratch MariaDB database (or `migrate:status` on the dev DB when asked) |

## Tables

**Core** (root migrations)
- `tenants`: name, slug (unique), legal_name, gstin, phone, email, settings(json), is_active
- `outlets`: tenant_id, name, code (unique per tenant, used in bill numbers), address, city, state_code (GST), pincode, phone, gstin, fssai, timezone (default Asia/Kolkata), settings(json), is_active
- `roles`: tenant_id, name (unique per tenant), permissions(json list of keys, `["*"]` = all), is_system
- `users`: tenant_id (null = platform admin), outlet_id (null = all outlets), role_id, name, email (nullable, unique), phone, username (unique per tenant), password, pin (hashed, **unused**), is_active, remember_token
- `audit_logs`: tenant_id, outlet_id, user_id, event, subject_type/subject_id (ULID morph), reason, properties(json)
- Laravel: `sessions` (user_id is a ULID), `password_reset_tokens`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` (queues are `sync`, so these stay empty), `personal_access_tokens` (Sanctum, unused)

**Setup**
- `areas`(outlet_id, name, sort_order, is_active), `dining_tables`(outlet_id, area_id, name, capacity, sort_order, is_active), `stations`(name, sort_order),
  `printers`(outlet_id, name, connection `network|windows`, address, port, paper_width 58|80, prints_bills, station_ids(json), copies, is_active),
  `tax_groups`(name, components(json `[{name, rate}]`), sort_order)

**Menu**
- `menu_categories`(parent_id, name, sort_order, is_active), `menu_items`(category_id, name, short_code, online_name, description, food_type, price, tax_group_id, station_id, hsn_code, sort_order, is_active),
  `item_variations`(item_id, name, price, sort_order, is_active), `addon_groups`(name, min_select, max_select, sort_order), `addons`(addon_group_id, name, price, food_type, sort_order, is_active),
  `item_addon_groups`(item_id, addon_group_id, sort_order), `item_prices`(item_id, variation_id?, outlet_id?, area_id?, order_type?, price)

**Billing**
- `business_days`(outlet_id, business_date, opened_at/by, opening_cash, closed_at/by, expected_cash, counted_cash, denominations(json), summary(json — the frozen Z report))
- `orders`(outlet_id, business_day_id, business_date, order_no, bill_no, bill_seq, order_type, status `open|billed|settled|cancelled`, table_id, area_id, pax, customer_name/phone/address/gstin, notes,
  captain_id, created_by, **snapshots**: prices_include_tax, service_charge_percent, discount_type/value/reason; **totals**: sub_total, discount_amount, service_charge_amount, tax_total, tax_breakdown(json), round_off, grand_total, paid_total;
  billed_at, settled_at, cancelled_at/by, cancel_reason)
- `order_items`(order_id, item_id, variation_id, **name** (frozen), food_type, quantity, cancelled_quantity, unit_price (item/variation + add-ons), addons(json `[{id,name,price}]`), note, station_id, tax_group_id, **taxes**(json frozen), discount_percent, is_complimentary, kot_id (null = unsent), line_total, taxable_amount, tax_amount)
- `kots`(order_id, kot_no, type `new|cancel`, station_id, lines(json `[{order_item_id,name,quantity,note,addons,food_type}]`), reason, status (reserved), printed_at)
- `payments`(order_id, business_date, method `cash|card|upi|wallet|due|other`, amount, tendered, reference), `cash_entries`(business_day_id, type `in|out|expense`, amount, reason)
- `item_outlet_status`(outlet_id, item_id, out_of_stock) — unique (outlet_id, item_id), `number_sequences`(key PK, value) — **no ULID, no tenant**: keys encode the outlet

## Inspecting the schema (read-only)
```bash
MARIA="/d/apps/wamp64/bin/mariadb/mariadb11.4.9/bin/mariadb.exe -h 127.0.0.1 -P 3307 -u root restaurant_pos"
$MARIA -e "SHOW TABLES"
$MARIA -e "SHOW CREATE TABLE orders\G"
$MARIA -e "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE FROM information_schema.columns WHERE table_schema='restaurant_pos' AND table_name='orders'"
```
Don't dump personal data into the chat: use `COUNT(*)` or select only the columns you need.

## Demo data
`php artisan db:seed --class=DemoDataSeeder` builds "Spice Route" (menu of 25 items, 16 tables, 3 printers, staff `asha`/`ravi`/`meera`/`imran`/`suresh`, password `demo1234`,
a closed day and a busy today). It calls `pos:install`, so run it on a **scratch** database; `npm run docs` does exactly that on a temporary SQLite file.
