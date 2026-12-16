# Data Migration Guide: Supabase (Postgres) → MySQL

This is the **one-time** data cutover for the Laravel/MySQL conversion.
It is separate from, and must never be confused with, the GitHub Actions
deploy pipeline (`.github/workflows/deploy.yml`), which runs on every push
and only ships *code* — it never touches data.

## What this does

`php artisan migrate:from-supabase` reads every row of every live
application table from the Supabase Postgres project (read-only) and
writes it into this app's own MySQL database (idempotent upsert, safe to
re-run).

- **79 real application tables** + the `users` table (populated from
  Supabase's `auth.users`), in strict FK-safe dependency order matching
  `database/migrations/`.
- **3 Postgres views are intentionally excluded**: `sales_financial_ledger`,
  `v_batch_expiry_status`, `v_inventory_current_stock`. These hold no data
  of their own — they are derived queries. They must be reproduced as
  Eloquent query scopes / report service methods in the application layer
  (see `app/Services/Reports/`), not migrated as data.
- Converts Postgres `jsonb`/`json` columns to JSON strings MySQL will
  accept, and reformats Postgres's `+00`-suffixed timestamps
  (`2026-08-22 14:11:09.292352+00`) into plain MySQL `DATETIME`/`DATE`
  values (MySQL rejects the Postgres UTC-offset suffix outright).
- Verifies row counts for every table, and `SUM()` of the key financial
  column for the 11 money-bearing tables (`sales`, `sale_items`,
  `transactions`, `accounts`, `dues`, `due_collections`, `purchases`,
  `purchase_items`, `expenses`, `supplier_payments`,
  `personal_ledger_transactions`) after every run, failing loudly on any
  mismatch.
- Idempotent: safe to run more than once. Uses `upsert()` keyed on each
  table's real primary key (including the handful of tables with a
  composite or non-`id` key — `shop_settings`, `supplier_purchase_balances`,
  `user_active_shop`, `user_permissions`, `pur_number_counters`,
  `product_code_counters`).
- Temporarily disables MySQL foreign-key checks for the duration of a real
  (non-dry-run) load, since the data already satisfied Postgres's own FK
  constraints on the source side — re-enabled automatically afterward
  (`finally` block), even on error.

## Required configuration

Add to `.env` (already scaffolded in `config/database.php` as the
`supabase` connection — never the app's own `pgsql`/`mysql` connections):

```
SUPABASE_DB_URL=postgresql://<user>:<password>@<host>:<port>/<database>?sslmode=require
```

This is exactly the `SUPABASE_DB_URL` value already stored as a GitHub
Actions secret on this repo (`contactmdariful/kanchantelecom`). Pull it
from Supabase's project settings → Database → Connection string (URI),
using the **direct connection** (not the pooled/transaction-mode one —
long-running chunked reads should use the direct connection).

## How to run it

```bash
# 1. ALWAYS dry-run first. This only counts/reports — zero writes.
php artisan migrate:from-supabase --dry-run

# 2. Review the dry-run output. Every table should show a sensible
#    row count. Nothing should say "ERROR".

# 3. Run for real.
php artisan migrate:from-supabase

# 4. Check the final summary block - every table must say "OK (N rows)"
#    or "empty (0 rows)". If anything says "MISMATCH" or "ERROR", STOP -
#    do not proceed to DNS cutover / going live until it's resolved.
```

Useful flags:

- `--only=sales,sale_items` — migrate only specific tables (for retrying
  a single table after fixing an issue).
- `--skip=audit_logs,ui_events` — skip specific tables (e.g. very large
  non-critical log tables, if a first pass needs to be fast).
- `--chunk=500` — smaller read chunks if the source connection is slow or
  memory-constrained (default 1000).

Expected runtime against the real dataset (as of 2026-12-16, per the live
`pg_stat_user_tables` snapshot): the two biggest tables are
`inventory_ledger` (~7,300 rows) and `audit_logs` (~6,500 rows); total
across all 79 tables is roughly 35,000–40,000 rows. This should complete
in well under 5 minutes on ordinary hosting.

## What was actually tested before this guide was written

Real access to the live `SUPABASE_DB_URL` is not available in this
development/agent environment (it is a write-only GitHub Actions secret).
To validate the command's *mechanics* against real data content without
ever writing to the live Supabase project, this was tested against a
local throwaway Postgres mirror, loaded with real production rows pulled
**read-only** via direct `SELECT`s against the live project:

- All 44 non-empty tables with **full real data** for every table under
  ~1,150 rows, and a capped 1,500-row sample (ordered by `created_at`) for
  the 9 largest tables (`sales`, `sale_items`, `sale_item_stock_allocations`,
  `transactions`, `stock_items`, `stock_movements`, `inventory_ledger`,
  `audit_logs`, `inventory_movements`).
- The 5 real `auth.users` rows, migrated through the same `users`-specific
  code path the production command uses.
- Ground-truth `COUNT(*)`/`SUM(...)` for every financial table, captured
  directly from the live project before any sampling, for comparison.

Running the command against this mirror → a real local MySQL database
found and fixed two real bugs (both now fixed in the committed command):

1. **Timestamp format**: Postgres's `+00`-suffixed timestamps are rejected
   outright by MySQL's `DATETIME` columns. Fixed by detecting `timestamp`/
   `timestamptz`/`date` columns from the schema notes and reformatting
   every value through Carbon before insert.
2. **Non-`id` primary keys**: six tables (`shop_settings`,
   `supplier_purchase_balances`, `user_active_shop`, `user_permissions`,
   `pur_number_counters`, `product_code_counters`) don't use a single
   `id` uuid primary key. Fixed with an explicit composite-key map and a
   whole-table (non-chunked) copy path for these small tables.

After both fixes, two full clean runs were completed end-to-end against
the local mirror with **zero errors and zero mismatches**, and a second
run confirmed byte-for-byte identical output to the first (idempotency
confirmed - safe to re-run). For the tables that were **not** row-capped
(`accounts`, `dues`, `purchases`, and all smaller tables), the resulting
MySQL `SUM()` values matched the live-project ground truth **exactly**:

| table     | live ground truth | migrated (local test) |
|-----------|-------------------|------------------------|
| accounts  | 544500.00          | 544500.00              |
| dues      | 273980             | 273980                 |
| purchases | 1514967.0          | 1514967.0              |

The 9 row-capped big tables cannot be sum-verified against the full
ground truth in this test (only a 1,500-row slice was loaded locally),
but the command's verification logic itself (count + sum check per
table) is exactly what will catch any discrepancy on the real, uncapped
production run.

## After running

1. Spot-check a few records by hand (e.g. one sale, its line items, and
   the resulting due) in both the old (Supabase/Lovable) UI and a
   `php artisan tinker` session or direct MySQL query, to sanity-check
   the migrated data looks right end to end, not just count-correct.
2. Run `php artisan migrate:from-supabase` **again** right before the
   final DNS cutover, to pick up any data written between the first run
   and go-live (it's idempotent - safe to run as many times as needed).
3. Do **not** run this command automatically on every deploy. It is a
   manual, one-time (or few-times, during the transition window) cutover
   step - never wire it into `.github/workflows/deploy.yml`.
