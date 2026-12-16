---
name: db-schema
description: Look up the real tables, columns, indexes and sample counts of the Restaurant POS database (MariaDB `restaurant_pos` on WAMP port 3307, or the SQLite demo database) read-only. Use before writing queries or migrations, or when unsure which table or column holds something or what an existing row looks like.
---

# Inspect the schema (read-only)

The migrations are the source of truth (`Modules/*/database/migrations/`, `database/migrations/`); `.claude/docs/database.md` summarises every table. To see what is **actually** in the
local database, query it. WAMP's MariaDB must be running (port **3307**; if connections are refused, ask the user to start WAMP).

```bash
MARIA="/d/apps/wamp64/bin/mariadb/mariadb11.4.9/bin/mariadb.exe -h 127.0.0.1 -P 3307 -u root restaurant_pos"

$MARIA -e "SHOW TABLES"
$MARIA -e "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.columns WHERE table_schema='restaurant_pos' AND table_name='orders' ORDER BY ORDINAL_POSITION"
$MARIA -e "SHOW CREATE TABLE orders\G"                                  # indexes, engine, charset
$MARIA -e "SHOW INDEX FROM users"
$MARIA -e "SELECT migration, batch FROM migrations ORDER BY id DESC LIMIT 10"            # what has been run
$MARIA -e "SELECT engine, COUNT(*) FROM information_schema.tables WHERE table_schema='restaurant_pos' GROUP BY engine"   # must be all InnoDB
$MARIA -e "SELECT status, COUNT(*) FROM orders GROUP BY status"          # counts, not personal data
```

Without MariaDB (or to inspect the demo data), build a throwaway SQLite copy: set `DB_CONNECTION=sqlite DB_DATABASE=<file>` in the environment, run
`php artisan migrate --force` and `php artisan db:seed --class=DemoDataSeeder --force`, then query the file with `php -r` + PDO. (`npm run docs` does this automatically in a temp folder.)

## Rules
- Only `SELECT`, `SHOW`, `DESCRIBE`, `information_schema`. No `INSERT/UPDATE/DELETE/ALTER/DROP/TRUNCATE`, `migrate:fresh` or `db:wipe` on the local MariaDB unless the user explicitly asks in this conversation.
  Running `php artisan migrate` forward is fine only when the user asked for it (they have, in the past, after a schema change).
- Don't dump personal data (staff names, phones, customer names/addresses, GSTINs) into the chat; use `COUNT(*)` or `LIMIT 1` with only the columns you need.
- The local DB may lag the code (a migration not yet run). If code references a missing column, check `migrate:status` before assuming the code is wrong.
- Soft-deleted rows are still there: add `WHERE deleted_at IS NULL` when counting what the app sees.
- When proposing a schema change, write the **migration** (not loose SQL) using `$table->tenantKeys()`; remember InnoDB, JSON column shapes in `database.md`, and no foreign-key constraints (project convention).
