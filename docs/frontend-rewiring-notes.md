# Phase 6: Frontend API Rewiring (Supabase Compatibility Shim)

## The problem

The React/TypeScript frontend (`contactmdariful/dokan-managment`) talks to
Supabase directly from ~104 files, via the `supabase` client exported by
`src/integrations/supabase/client.ts`:

- 163 files import `supabase` from `@/integrations/supabase`
- 132 `.from(table)` query-builder chains (`.select/.insert/.update/.upsert
  /.delete/.eq/.neq/.gt/.gte/.lt/.lte/.in/.is/.not/.like/.ilike/.match/.or
  /.order/.limit/.range/.single/.maybeSingle`), including embedded
  relational selects like `.select('*, accounts(name)')`
- 109 `.rpc(name, args)` calls, 92 distinct RPC names
- Auth: `getSession/getUser/onAuthStateChange/resetPasswordForEmail/
  setSession/signInWithPassword/signOut/updateUser` across 21 files
- Realtime: `supabase.channel()` / `postgres_changes` in 3 files
  (`useDriftAlerts.ts`, `useBusinessRealtime.ts`, `useInventoryRealtime.ts`)

The project's standing constraint is that **nothing may change or be
missing** in behavior. Rewriting all ~163 call sites to a new API shape
would be the riskiest possible way to satisfy that constraint — every
file would need to be re-reviewed for subtle behavioral drift.

## The approach: one centralized compatibility shim

Instead, this phase replaces **one file** — `src/integrations/supabase/
client.ts` — with a drop-in object that implements the same
`supabase-js` method surface the other 163 files already call, but
routes every call to the new Laravel backend instead of Supabase Cloud.
No other frontend file changes.

```
frontend (163 files, unchanged)
   │  supabase.from('table').select(...).eq(...)...
   │  supabase.rpc('name', args)
   │  supabase.auth.*
   │  supabase.channel(...)
   ▼
client.ts  (NEW — the only file that changes)
   │  translates the chained builder calls into one JSON spec
   ▼
POST /api/db/query          (generic .from() query engine)
POST /api/db/rpc/{function} (named RPC dispatch)
POST /api/auth/*            (already built, Phase 2)
```

## What's built and tested (this session)

### `POST /api/db/query` — generic query engine

Backed by `app/Services/Db/QueryExecutor.php`, `TableModelMap.php`,
`RelationResolver.php`, routed through `app/Http/Controllers/Api/
DbController.php`.

Request shape:
```json
{
  "table": "accounts",
  "action": "select | insert | update | upsert | delete",
  "select": "id, name, customers(name, phone)",
  "filters": [{"col": "status", "op": "eq", "value": "active"}],
  "or": "col.op.value,col.op.value",
  "order": [{"col": "name", "ascending": true}],
  "limit": 10, "offset": 0, "range": [0, 9],
  "single": false, "maybeSingle": false,
  "count": "exact",
  "payload": { ... },
  "upsertOn": ["id"]
}
```
Response shape always mirrors supabase-js: `{data, error, count}`.

**Tested live against a local MySQL copy of real production data**
(migrated via the Phase 5 command):
- plain `select` with `order`/`limit` ✅
- filter (`eq`) ✅
- `count: 'exact'` ✅
- `maybeSingle` ✅
- **embedded `belongsTo` select** (`sales.select('id, customer_id,
  customers(name, phone)')`) — resolved dynamically from the FK
  constraint dump, no Eloquent relation methods needed ✅
- **embedded `hasMany` select** (`sales.select('id, sale_items(id,
  quantity, total)')`) — same dynamic FK resolution ✅
- `insert` with `.select()` (returning) — correctly auto-filled
  `shop_id` via the existing `BelongsToShop` trait ✅
- `update` with `.select()` (returning) ✅
- `delete` with `.select()` (returning) ✅

**Bug found and fixed in this session:** every code path that turned a
fetched Eloquent model into a plain row used a raw `(array) $model`
cast. That exposes Eloquent's internal, null-byte-prefixed private
properties (`\0*\0attributes`, `\0*\0original`, `\0*\0casts`, ...)
instead of the actual column values — every single `select` response
was unusable before this fix. Replaced with a `rowToArray()`/
`rowsToArray()` helper that calls `$model->toArray()` for real models
and only falls back to `(array)` for plain `stdClass` rows from
`DB::table()`. Verified fixed by re-running every test above.

### `POST /api/db/rpc/{function}` — named RPC dispatch

Backed by `app/Services/Db/RpcDispatcher.php`. Routes an exact RPC name
to the already-built Phase 3/4 Eloquent service, tolerating both
Postgres's underscore-prefixed arg names (`_sale_id`) and plain ones
(`sale_id`).

**Bug found and fixed in this session:** the dispatcher originally
built every service with `new XService(...)`. Several services declare
constructor-injected dependencies (`InvAdjustStockService` needs an
`InventoryService`; `CancelSaleService` needs `InventoryService` +
`DueCollectionReversalService`; `VoidReturnExchangeService` needs both
of those *and* `CancelSaleService`; etc.) — `new XService` with no args
threw `ArgumentCountError` immediately for any of those. Fixed by
switching every dispatch line to `app(XService::class)` so Laravel's
container resolves the full dependency graph. Verified by resolving
all 7 multi-dependency services through the container directly, and by
live end-to-end testing of two of them (`inv_adjust_stock`, `cancel_sale`).

**Live-tested against real migrated data**, including full business
round-trips with balance/state verification:
- `has_role` (true/false against real `user_shop_roles` row) ✅
- `set_active_shop` ✅
- unmapped RPC name → clean `501 NOT_IMPLEMENTED` (not a crash) ✅
- `get_account_opening_balance`, `get_account_daily_summary` ✅
- `get_erp_sales_report`, `get_sale_items_with_cogs` (real sales/COGS data) ✅
- `post_cash_transaction` → `void_cash_transaction`: balance moved on
  post, reverted to pre-post state on void, transaction `status`
  flipped to `voided` ✅
- `post_expense` → `void_expense`: balance debited on post, restored on
  void, expense row hard-deleted on void (matches the original's bare
  `DELETE`) ✅
- `inv_adjust_stock` (increase, reason=correction) — ledger movement +
  adjustment row created ✅ (also exercised the real
  `insufficient_account_balance` guard rejecting an underfunded attempt —
  that's correct Phase 3 business logic, not a bug)
- `cancel_sale` — real migrated sale flipped `confirmed` → `cancelled` ✅

Session update (2026-12-20): ported and live-tested 1 more -
`get_erp_cash_overview` (65 of 92 now wired). New method
`DashboardOverviewService::erpCashOverview()` (same file as the
earlier `accountsOverview()`/useAccountsOverview() port, but kept as
a distinct method since the RPC's actual return shape is a flat
per-account table with the original's exact column names
(`account_id`/`account_name`/`today_inflow`/`today_outflow`/
`variance`), not the grouped `{accounts, totals, grand, hasVariance}`
shape the dashboard widget hook needs. Confirmed via
`pg_get_functiondef` that the two share the identical per-account
balance/variance formula, so `erpCashOverview()` duplicates just
that computation rather than reusing `accountsOverview()`'s output.
Faithfully preserves the original's nullable-shop edge case
(`v_shop IS NULL OR a.shop_id = v_shop` becomes a no-op when the
caller has no active shop set, returning every active account across
every shop, rather than throwing) via a conditional `->where()`
instead of `Authz::currentShopId()`'s throwing helper. Also
discovered and preserved a genuine ordering subtlety: the original's
`ORDER BY a.account_type, a.name` relies on `account_type` being a
Postgres enum (sort order mobile_banking, bank, cash, other,
mobile_recharge, confirmed via `pg_enum.enumsortorder`) rather than
alphabetical order — verified the MySQL column is *also* declared as
an `ENUM('mobile_banking','bank','cash','other','mobile_recharge')`
in the exact same order, so Eloquent's plain `->orderBy('account_type')`
already reproduces the original ordering with no extra code needed.
Verified against real data: the 15 real active accounts in
`ktms_test`, ordered exactly as expected; one account's
(`bKash Agent`) variance (275,760) matched an independent raw SQL
computation exactly; the nullable-shop edge case (caller with no
`user_active_shop` row) correctly returned all 15 accounts instead
of throwing.

Session update (2026-12-20, later still): ported and live-tested 1
more - `get_erp_financial_summary` (66 of 92 now wired). New service
`app/Services/Reports/ErpFinancialSummaryService.php`. Deliberately
has NO authorization check at all, matching the original exactly
(any authenticated caller gets the full, org-wide, non-shop-filtered
aggregate across every confirmed sale and every active transaction
system-wide).

**Significant bug found and fixed in this RPC and two already-shipped
ones** (`get_erp_cash_overview`, `get_account_period_summary`):
every Eloquent model whose table has a shop_id column (Sale,
Transaction, Account, DailyClosing, etc.) carries a `ShopScope`
global scope that auto-restricts queries to the caller's active
shop, and - critically - forces a hard `1=0` (zero rows) for an
authenticated non-super-admin caller with NO active shop set. That
default-deny behavior is the right mirror of Postgres RLS for the
large majority of RPCs (which legitimately scope to the caller's own
shop), but a handful of RPCs are genuinely org-wide/unscoped in the
original SQL - no `shop_id` reference at all, or an explicit
`v_shop IS NULL OR a.shop_id = v_shop` no-op for a shop-less caller.
For those, the ShopScope silently narrowed (or completely zeroed)
results no caller of the real Postgres function would ever have
gotten. All three affected services were fixed to call
`withoutShopScope()` on every Eloquent query against a shop-scoped
model (including through relations, e.g. `$account->transactions()
->withoutShopScope()`). `AccountPeriodSummaryService`'s single-
account branch had a second, related bug: it reused
`AccountStatementService::openingBalance()`, which was built for a
*different* original function (`get_account_daily_summary`) that
*does* assert shop ownership - wrongly importing that assertion into
`get_account_period_summary`, whose real delegate
(`get_account_opening_balance`) has no such check at all. Fixed to
use the already-existing assertion-free `inlineOpeningBalance()`
helper for both branches instead.

This was caught because this session's test discipline happened to
use an ordinary (non-super-admin) caller with no active shop set for
the very first time on one of these RPCs - every earlier test of
`get_erp_cash_overview`'s nullable-shop edge case had used a
super_admin test user, which bypasses ShopScope entirely regardless
of shop, masking the bug. Re-verified all three RPCs live afterward
with a genuine ordinary/no-shop caller: `get_erp_financial_summary`
August-2026 totals (net sale ৳159,350, cash in/out ৳344,538/
৳336,540) matched independent raw SQL sums exactly; the
previously-zeroed `get_erp_cash_overview` call now correctly returns
all 15 real active accounts with the same per-account variance as
before; `get_account_period_summary`'s single-account branch (which
previously threw `AuthorizationException` for a no-shop caller) now
returns real inflow/outflow (৳9,850/৳7,850 for one account in
August) matching direct SQL exactly, and its aggregate branch
(৳344,538/৳336,540) matches too. No other already-shipped RPC
appears to share this exact precondition (most either require/assert
shop ownership legitimately, or are already super_admin-gated so
ShopScope never applied in the first place) - audited the other
Reports services (`MonthlyProfitTrendService`, which uses raw
`DB::table()` query-builder calls rather than Eloquent models, so
ShopScope never applies there).

Session update (2026-12-20, later still): ported and live-tested 1
more - `get_executive_dashboard` (67 of 92 now wired). New service
`app/Services/Admin/ExecutiveDashboardService.php`. Gated to
super_admin only (`abort(403, 'forbidden')` otherwise, matching the
original's `RAISE EXCEPTION 'forbidden' USING ERRCODE = '42501'`).
Because the gate itself requires super_admin, and `ShopScope`
already bypasses itself for super admins, this RPC needed none of
the `withoutShopScope()` workarounds from the previous update - the
only caller who can ever reach the code is already exempt. Built
entirely on raw `DB::table()` query-builder calls (never Eloquent
models) to mirror the original SQL literally and sidestep any
global-scope risk regardless. Reproduces the original's 9-branch
date-range resolution (`today`/`yesterday`/`last_7`/`last_30`/`mtd`/
`last_month`/`this_year`/`custom`/default-to-mtd) and its specific
per-line gross-profit formula (`unit_price - COALESCE(stock_item.
cost_price, product.purchase_price, 0)) * quantity` - deliberately
NOT `sale_items.unit_cost`, which exists in the schema but is not
what the original RPC actually reads.

Verified against real data: authorization correctly denied
(`{"error":{"message":"forbidden"}}`) for a non-super-admin caller;
for a super_admin caller with `p_range=custom` over August 2026,
`range_sales` (৳159,350) matched the already-verified August total
exactly, and `gross_profit` (৳75,287), `pending_dues` (39),
`cash_balance` (৳56,330), `bank_balance` (৳395,608), `low_stock_count`
(434) and `out_of_stock_count` (354) all matched independent raw SQL
computations exactly; `last_month` with today pinned at 2026-12-20
correctly resolved to 2026-11-01..2026-11-30.

Session update (2026-12-20, later still): ported and live-tested 2
more - `get_cash_account_reconciliation`, `stock_reconciliation_report`
(69 of 92 now wired). New services
`app/Services/Reports/CashAccountReconciliationService.php` and
`app/Services/Inventory/StockReconciliationReportService.php`. Both
have NO authorization check at all, matching their originals exactly
(any authenticated caller can reconcile any account/shop by id).
`CashAccountReconciliationService` uses `withoutShopScope()`
throughout (same ShopScope pitfall as the previous update);
`StockReconciliationReportService` is built entirely on raw
`DB::table()` calls so the issue never arises. The cash
reconciliation RPC has two genuinely distinct balance concepts
worth noting: `opening_balance`/`closing_balance` are period-scoped
(snapshot-preferring, as of `_date_from`), while `variance` compares
the account's raw `current_balance` against a date-unbounded
lifetime-ledger replay - independent of the `_date_from`/`_date_to`
the caller passed in for the other columns, exactly as the original
computes it via a separate un-filtered subquery. The stock
reconciliation RPC counts received/sold/damaged/returned/current
stock via five independent product-grouped counts (not joined to
each other) and only lists a product if it appears in at least one
of those five sets, ordered by `ABS(variance) DESC, name`.

Verified against real data: the cash reconciliation for the bKash
Agent account over August 2026 (cash_in ৳9,850, cash_out ৳7,850,
variance ৳275,760) matched the already-verified
`get_erp_cash_overview` variance for the same account exactly; the
stock reconciliation report for the real shop returned 487 rows,
and its top (largest-variance) row's received/sold/current_stock
(566/148/27, expected 418, variance -391) matched independent raw
SQL exactly; the 487-row total also matched an independent
UNION-based distinct-product-id count. Both tested over HTTP with an
ordinary (non-super-admin, no-active-shop) caller per this session's
new testing discipline.

Session update (2026-12-20, later still): ported and live-tested 2
more - `audit_account_reconciliation`, `audit_invoice_integrity` (71
of 92 now wired). New services
`app/Services/Audit/AccountReconciliationAuditService.php` and
`app/Services/Audit/InvoiceIntegrityAuditService.php`. Both are
scoped to the caller's OWN `current_shop_id()` with NO super_admin
bypass, unlike most other RPCs - a super_admin with no active shop
set gets zero rows/all-zero counts here too, since the original's
`a.shop_id = public.current_shop_id()`/`s.shop_id = public.
current_shop_id()` never matches a NULL shop_id regardless of role.
Built on raw `DB::table()` calls specifically so the usual ShopScope
global scope - which DOES bypass for super_admins - couldn't
accidentally widen either RPC's result for a super_admin caller
beyond what the original SQL actually returns them.

Verified against real data with a genuine shop member (an
active `user_shop_roles` row, not just a `user_active_shop` pointer -
confirmed live that `Authz::currentShopId()` requires actual
membership, not merely an active-shop selection, matching its own
documented behavior): `audit_account_reconciliation` returned 23
accounts for the real shop (matching a direct `COUNT(*)` with no
`status='active'` filter, correctly including inactive accounts the
earlier RPCs exclude), and the bKash Agent account's `active_sum`
(570) and `active_txn_count` (26) matched independent raw SQL
exactly; `audit_invoice_integrity` returned `total_sales: 1500`
matching the shop's real sales count exactly, with all other counts
correctly zero (every real sale has a well-formed, unique
`business_invoice_no` and a valid customer link). Both RPCs
correctly returned the all-zero/empty shape for a caller with no
active shop.

Session update (2026-12-20, later still): ported and live-tested 2
more (the first mutating RPCs ported this session) -
`scan_inventory_drift`, `resolve_drift_alert` (73 of 92 now wired).
New services `app/Services/Inventory/InventoryDriftScanService.php`
and `app/Services/Inventory/ResolveDriftAlertService.php`.

**Schema divergence found**: the original's upsert relies on a
Postgres PARTIAL unique index
(`ON CONFLICT (shop_id, product_id) WHERE resolved_at IS NULL` -
"at most one *unresolved* alert per product, any number of resolved
historical ones"). The migrated MySQL table has NO such constraint
at all (confirmed via `SHOW CREATE TABLE` - MySQL has no partial/
filtered unique index equivalent, and the migration simply dropped
it). Reproduced the intended semantics manually: for each
(shop_id, product_id) with a nonzero delta, update the existing
unresolved alert if one exists, else insert a new one, all inside a
single `DB::transaction()`.

**Genuine pre-existing bug found and faithfully preserved (not
fixed)**: `sale_items.product_id` is nullable in BOTH the original
Postgres schema and this migration (for extra line items - fees,
discounts, labor charges not tied to a real product), while
`inventory_drift_alerts.product_id` is NOT NULL in both schemas too
(confirmed via `information_schema` on the live Supabase project).
The original's `sold` CTE groups by `(shop_id, product_id)` with no
`IS NOT NULL` filter, so for any shop with confirmed sales that
include NULL-product-id line items, the original function's own
INSERT would violate its own NOT NULL constraint identically - not a
porting divergence, a real dormant bug in the original production
function. The real shop in `ktms_test` has 422 such sale_items; the
port was NOT given a `whereNotNull('product_id')` workaround the
original lacks, so it throws the equivalent MySQL constraint-
violation error when scanning this shop's real data, exactly
matching what the original would do.

Verified thoroughly: isolated and called the private metrics-
computation method directly via reflection first, confirming it
correctly computes 488 rows (487 real products + exactly one
NULL-product_id aggregate row, sold_qty 421) with no errors of its
own - the crash is purely at the INSERT step, precisely where the
original would also crash. Independently recomputed one real
product's drift metrics by hand (received 2, sold 0, damaged 1,
returned 0 → expected 1, actual 0, delta -1) before running the live
scan, to have a hand-checked expectation ready. Ran the live HTTP
scan against the real shop and confirmed it throws the expected
error, and confirmed the surrounding `DB::transaction()` rolled back
every already-processed upsert from that run with zero partial
writes (checked all 5 pre-existing real alert rows' `updated_at`
timestamps were untouched afterward) - exactly as a single failing
statement inside a Postgres plpgsql function body would also abort
the whole transaction. `resolve_drift_alert` was verified
independently of the scan (it operates on existing alert rows, not
affected by the scan bug): a real unresolved alert was resolved
successfully (`resolved_at`/`resolved_by`/`resolve_note` set
correctly), re-resolving the same now-resolved alert was confirmed
to be a true no-op (the second call's note was NOT applied, matching
the original's `WHERE ... AND resolved_at IS NULL` guard), a
nonexistent alert id correctly returned "Alert not found", and a
real cashier-role (non-admin) user was correctly denied with "Not
allowed". The one real test resolve was reverted and all test users
cleaned up afterward, leaving the real data exactly as found.

Session update (2026-12-20, later still): ported and live-tested 1
more - `unlock_daily_closing` (74 of 92 now wired). New service
`app/Services/Finance/UnlockDailyClosingService.php`. Requires an
active shop context, requires `is_manager()`, and requires the
closing belong to the caller's own active shop unless the caller is
super_admin. Deletes the `daily_closings` row and writes an
`unlock`/`daily_closing` `audit_logs` entry capturing the closing's
own `closing_no`/`date`/`account_id` BEFORE the delete, matching the
original's `SELECT * INTO v_row ... DELETE ...` ordering exactly.

Verified against a synthetic throwaway closing row (far-future date,
real shop/account, cleaned up afterward - never touched a real
historical closing, since this RPC deletes its target): a cashier
(non-manager) was correctly denied ("Only managers can unlock
closings"); a nonexistent id correctly returned "Closing not found";
a real manager successfully unlocked the synthetic closing, which
was confirmed actually deleted from `daily_closings` afterward, with
the audit log row's `details` JSON matching the pre-delete
`closing_no`/`date`/`account_id` exactly.

Session update (2026-12-20, later still): ported and live-tested 3
more - `hard_delete_account`, `hard_delete_purchase`,
`hard_delete_stock_item` (77 of 92 now wired). New services:
`app/Services/Finance/HardDeleteAccountService.php`,
`HardDeletePurchaseService.php`, `HardDeleteStockItemService.php`.
All three require an active shop and `Authz::isAdminOrSuper()`
(confirmed via `pg_get_functiondef` that the original's
`is_shop_admin_or_super()` is logically identical to
`is_admin_or_super(_uid)`, which `isAdminOrSuper()` already ports),
plus an explicit "belongs to a different shop" check against the
caller's own active shop (no super_admin-crosses-shops exception in
the originals, unlike `unlock_daily_closing`). Each has its own
single hard safety guard, reproduced exactly and nothing more:
`hard_delete_account` refuses if the account still has any
`transactions` rows (count > 0) but then unconditionally cascades
deletes through `expenses`/`due_collections`/`installment_payments`/
`supplier_payments`/`reconciliations`/`daily_closings`/
`mobile_banking_services` with no row-count check on any of those -
that asymmetry is the original's own behavior, not a porting gap;
`hard_delete_purchase` refuses unless `status = 'cancelled'`;
`hard_delete_stock_item` refuses if `status = 'sold'` but then
unconditionally cascades through `sale_items`/`stock_movements`.
Each writes its own `hard_delete` `audit_logs` entry with the
deleted row's own identifying fields captured before the delete.

Verified live against entirely synthetic rows (a zero-transaction
account, a cancelled purchase, an in-stock stock item - all created
and then actually hard-deleted by the RPC, confirmed removed from
their tables via direct SQL, with each audit log's `details`
checked against the pre-delete values) plus a synthetic account
with one synthetic transaction to exercise the transaction-count
guard without touching any real account (confirmed refused with
"Cannot delete account with 1 existing transaction(s)..."); a real
cashier (non-admin) user was correctly denied on all three with
each RPC's own "Only Shop Admin or Super Admin can permanently
delete ..." message, and a nonexistent id correctly returned "...
not found". All test users, the synthetic account/transaction used
for the guard test, and the resulting audit_logs rows were cleaned
up afterward.

Session update (2026-12-20, later still): ported and live-tested 3
more - `update_account_balance`, `update_customer_financials`,
`update_supplier_financials` (80 of 92 now wired). New services:
`app/Services/Finance/UpdateAccountBalanceService.php`,
`UpdateCustomerFinancialsService.php`,
`UpdateSupplierFinancialsService.php`.

`update_account_balance` requires only an active shop and that the
target account belong to it - no admin/manager role check in the
original at all, so any active shop member (confirmed with a real
cashier) can call it. It applies a raw additive delta to
`current_balance` via a single atomic `UPDATE ... increment`
(matching the original's single `UPDATE ... RETURNING`, no read-
modify-write race) and returns the new balance.

`update_customer_financials`/`update_supplier_financials` have no
active-shop requirement at all in the originals - authorization is
purely `is_super_admin()` OR `has_shop_role(uid, <row's own
shop_id>, ['shop_admin'])`, ported via the already-existing
`Authz::hasShopRole()`. Each argument uses Postgres `COALESCE`
semantics (a `null` argument leaves that column unchanged, it does
NOT null it out), reproduced by only including a key in the update
array when its value is non-null.

Verified live: a real cashier was correctly denied with "Not
authorized" on both financials RPCs, while `update_account_balance`
correctly succeeded for that same cashier (no role gate in the
original); a real shop_admin successfully updated a synthetic
account's balance (100 to 150 then to 120 across two calls,
matching 100+50-30), a synthetic customer's `credit_limit` (to
5000) while leaving `opening_balance` untouched at its original 0
(the null-argument COALESCE case), and a synthetic supplier's
`opening_balance` (to 777); a nonexistent id correctly returned
"Account not found"/"Customer not found"/"Supplier not found" for
each. All test users and synthetic rows were cleaned up afterward.

Session update (2026-12-20, later still): ported and live-tested 1
more - `repair_imei_integrity` (81 of 92 now wired). New service:
`app/Services/Audit/RepairImeiIntegrityService.php`. Requires
`is_manager()`. Runs the already-ported `audit_imei_integrity()`
(`ImeiIntegrityAuditService`) and, for each auto-fixable row with a
product_id (optionally filtered to a caller-supplied
`_stock_item_ids` list), applies up to three INDEPENDENT fixes - a
row that's not auto_fixable, or has no product_id, skips ALL fixes
entirely and goes straight to manual_review (an all-or-nothing gate,
confirmed live: a synthetic item with both a fixable whitespace
issue AND a non-auto-fixable digit-format issue got NO fix applied
at all, exactly matching the original): (1) `imei_with_whitespace`
strips whitespace/control chars from imei1/imei2; (2) the three
`status_*` issues are mutually exclusive among themselves
(elsif-chain) - revert-to-in-stock, mark-as-sold-with-active-sale,
or attach-existing-sale-id/else-manual-review; (3) a
`relink_variant_to_color`/`relink_variant_to_active`/
`restore_color_variant` suggested_action looks up a matching active
`product_variants` row by (product_id, ram, storage, color) and
relinks stock_items/sale_items/stock_movements to it, sending the
row to manual_review (and skipping it from the "applied actions"
list, matching the original's CONTINUE) when `unit_color` is null.

A genuine inherited bug, deliberately reproduced rather than fixed:
the original's `v_target_variant` variable is declared ONCE outside
the whole loop and only reassigned inside the relink branch, so a
non-relink row's `target_variant_id` in the response silently
carries over whatever value was left by the most recently processed
relink row before it - confirmed live (a `trim_imei`-only action
correctly showed `target_variant_id: null` only because no relink
had run yet in that request). `color_variant_restores` is also
dead code in the original (declared, never incremented) and stays
always 0 here too.

Verified live against entirely synthetic stock items (never the
real shop's 132 genuinely broken rows, confirmed via an unrestricted
dry-run first, which made no writes): a real cashier was denied
"Only managers can repair IMEI data"; a non-auto-fixable row (valid
`imei_with_whitespace` + invalid-digit-format together) was
confirmed completely untouched after a non-dry-run apply; a
status_sold_but_sale_cancelled row was correctly reverted to
in_stock with sale_id cleared, even though its own suggested_action
routed it to manual_review for an unrelated reason (null
unit_color) - confirming the status-fix and relink branches really
are independent; a pure whitespace-only row (non-IMEI-tracked
product, so the digit-format check never applies to it) had its
imei1 actually trimmed in the database; and an archived-variant row
was successfully relinked to a matching active variant, confirmed
via direct SQL. All test users, stock items, a synthetic variant
pair, a synthetic cancelled sale, and the resulting imei_repair
audit_logs rows were cleaned up afterward.

Session update (2026-12-20, later still): ported and live-tested 2
more - `export_stock_movements`, `update_purchase_metadata` (83 of
92 now wired). New services:
`app/Services/Inventory/ExportStockMovementsService.php`,
`app/Services/Finance/UpdatePurchaseMetadataService.php`.

`export_stock_movements` authorizes against an EXPLICIT `p_shop_id`
argument, not the caller's own active shop - super_admin OR
has_shop_role(uid, p_shop_id, ['shop_admin','manager']) - so a
shop_admin/manager of shop A could export shop B's movements if
they happen to also hold that role in shop B, matching the original
exactly. Read-only, built on raw `DB::table()` joins (stock_movements
/products/stock_items/profiles). Reproduces the original's `cause`
derivation (COALESCE(reference_type, ILIKE-based guess from
movement_type)) and its LEAST(GREATEST(p_limit,1),20000) clamp.

`update_purchase_metadata` has no active-shop requirement -
authorization is super_admin OR Authz::isShopMember() against the
purchase's own shop (any active role, not just admin/manager), and
refuses to edit a cancelled purchase. Reproduces a genuine asymmetry
in the original: `reference_no` uses
COALESCE(NULLIF(btrim(_reference_no),''), reference_no) - a null OR
blank/whitespace-only value leaves the column unchanged - while
`notes` has no such guard at all and is set verbatim, including to
null, with no COALESCE. Logs an `update_metadata` audit_logs entry
with old/new values for both fields.

Verified live: `export_stock_movements` - a cashier was denied
"not_authorized"; a manager's unfiltered call with `p_limit=5`
returned exactly 5 real rows matching live data; a `p_cause=sale`
filter returned 6 rows, matching a direct `movement_type LIKE
'%sale%'` count exactly; `p_limit=0` clamped to 1 row and
`p_limit=99999` returned all 1500 real rows for the shop (clamped
to 20000, below which the actual row count governs).
`update_purchase_metadata` - a cancelled synthetic purchase was
correctly refused "Cannot edit a cancelled purchase"; a
whitespace-only `_reference_no` with a null `_notes` left
`reference_no` untouched while `notes` was nulled out, with the
audit log's old/new values confirmed exact; a real non-blank
`_reference_no` with surrounding whitespace was correctly `btrim`-ed
on write; a nonexistent id correctly returned "Purchase not found".
All test users and synthetic rows were cleaned up afterward.

Session update (2026-12-20, later still): ported and live-tested 3
more - `accounts_fresh_start`, `create_first_shop`,
`edit_cash_transaction` (86 of 92 now wired). New services:
`app/Services/Finance/AccountsFreshStartService.php`,
`app/Services/Admin/CreateFirstShopService.php`,
`app/Services/Finance/EditCashTransactionService.php`.

`create_first_shop` requires super_admin; creates the shop, grants
the creating super_admin an active `shop_admin` role in it, and sets
it as their active shop - all three in one DB transaction, matching
the original's RETURNS shops contract.

`accounts_fresh_start` is a destructive, shop-wide "start over"
operation requiring an active shop and `Authz::isAdminOrSuper()`.
`_new_openings` must be a JSON object whose keys are all real
account ids in the caller's own shop (any foreign/invalid key
refuses the whole call with a count of the bad keys, before
anything is touched). Captures a full "before" snapshot (every
account row, every about-to-be-deleted transaction/reconciliation
row) into `accounts_reset_snapshots` BEFORE deleting anything, then:
deletes only `manual`/`reconciliation`-referenced transactions (NOT
sale/purchase-linked ledger entries), deletes EVERY reconciliation
row in the shop with no reference_type filter at all (asymmetric
vs. the transactions delete - the original's own behavior), applies
new opening balances only to the accounts named in the payload, and
finally recomputes EVERY account's `current_balance` in the shop
(not just the ones with a new opening) from its now-remaining
ledger. The snapshot's JSON shape uses Eloquent's own attribute/cast
representation rather than a byte-for-byte copy of the original
Postgres row format - acceptable since this field is an audit/
manual-recovery trail only, never read back by other business
logic.

`edit_cash_transaction` has no authorization check of its own -
implemented, like the original, as "void the original leg(s), then
post a brand-new replacement entry" by delegating to the
already-ported `VoidCashTransactionService` (which enforces the
real active-shop/role authorization) and `PostCashTransactionService`.
Refuses to edit any transaction whose reference_type isn't
`manual`/`cash_in_linked`/`cash_out_linked`. Marks the NEW
transaction row(s) - never the original, now-voided one - with
`edited_at`/`edit_count++`, and logs an `edit_transaction` audit_logs
entry against the ORIGINAL transaction's id capturing before/after
amount, date and account.

Verified live: `create_first_shop` - a regular user was denied, a
super_admin's call created a shop and was confirmed (via direct SQL)
to hold both the new `shop_admin` `user_shop_roles` row and the
matching `user_active_shop` pointer. `accounts_fresh_start` - on a
synthetic shop with 2 accounts and 3 transactions (2 manual, 1
sale-linked), a call touching only one account's opening balance
correctly reported `manual_removed: 2`, left the untouched account's
opening_balance alone, recomputed both accounts' current_balance
from the surviving sale-linked transaction alone (confirmed via
direct SQL: 200+15=215 and 500+0=500), and correctly refused both a
foreign account id in `_new_openings` and a non-object payload.
`edit_cash_transaction` - posting then editing a manual Cash In
(amount changed, moved to a different account) correctly voided the
original transaction, created a new active one on the new account
with `edit_count=1`, recomputed both accounts' `current_balance`
correctly, and logged the edit audit entry against the original
transaction's id; editing a sale-linked transaction was correctly
refused, and a nonexistent transaction id correctly errored "not
found". The entire synthetic shop (accounts, transactions, snapshot,
roles) and all test users were deleted afterward.

### RPC backlog (4 of 92 distinct frontend RPC names — NOT yet ported)

Session update (2026-12-20, later still): ported and live-tested
`create_quick_purchase` and `update_quick_purchase` (88/92 RPCs now
ported). Both are faithful ports of the large, multi-step purchase-
creation/edit functions: line items, per-line stock_items (bulk
quantity-tracked or IMEI/serial-tracked with per-unit entries),
expiry-tracked `inventory_batches` + an `inventory_ledger` movement
per batched line (via the existing `InventoryService::
recordLedgerMovement()` port of `inv_record_movement`'s simpler
overload), payment-split validation against live account balances
(row-locked), supplier "Opening Stock" special-casing (forces the
purchase to read as fully paid with no real payment/transaction/
account-debit rows, exactly like the original), the
`pur_number_counters` auto-incrementing reference-number sequence,
`supplier_purchase_balances` aggregate upsert, and an idempotency-
key guard on `create_quick_purchase` (checked explicitly before
insert; the original's backing Postgres partial unique index on
`(shop_id, idempotency_key)` was never carried over by the MySQL
migration - a disclosed, inherited schema gap, the same class of
issue as the `inventory_drift_alerts` partial-unique-index gap found
earlier - so an extremely narrow concurrent-double-submit race is
possible here that the original's database constraint would have
prevented; the common case, an impatient repeat click, is still
handled correctly). `update_quick_purchase` additionally enforces a
"sold stock guard" (refuses to edit if any of the purchase's own
stock_items have already sold/returned/damaged) and an "expiry batch
guard" (refuses if any `inventory_ledger` row for this purchase has
`quantity_out > 0`), then does a full reverse-old/reapply-new cycle.

A genuine architecture correction made partway through this port: an
early draft of both services manually wrote
`accounts.current_balance` via raw query-builder `UPDATE`s (mirroring
the original SQL's own explicit `UPDATE accounts SET current_balance
= current_balance - ...` statements). That is wrong on this codebase
--- `accounts.current_balance` is a fully *derived* value
(`DerivesAccountBalance`/`SyncsAccountBalance`: every
`Transaction::create()`/`->delete()` on an Eloquent model instance
recomputes the account's balance from `opening_balance + SUM(active
transactions)` via model events), exactly mirroring what the
original Postgres schema's own `trg_accounts_derive_balance` BEFORE
UPDATE trigger does to the same explicit `UPDATE` statements in the
original functions (the docblock on `DerivesAccountBalance` explains
this was discovered and faithfully modeled in an earlier session). A
raw query-builder `->update()` bypasses Eloquent model events
entirely, so it would have silently overwritten the derived value
with an uncomputed, unvalidated one. Fixed to rely purely on
`Transaction::create()`/model-instance `->delete()` for every
account-balance effect, matching the already-shipped
`EditPurchaseService`/`CancelPurchaseService` precedent exactly (no
manual balance math in either of those). Caught and corrected before
any live test ran against real account rows.

Also corrected before testing: `PurNumberCounter` and
`SupplierPurchaseBalance` both have composite primary keys (no
single `id` column), so a loaded Eloquent model's own `->update()`
cannot target them (it filters by `id`, which doesn't exist on these
tables) - fixed to read-then-write through the query builder
directly under a row lock, matching the existing
`SupplierPurchaseBalance` read/write pattern already established in
`EditPurchaseService`/`CancelPurchaseService`.

`supplier_purchase_balances.outstanding_amount` is a `GENERATED
ALWAYS AS (purchase_total - paid_amount)` column in the original
Postgres schema, migrated to MySQL as a plain nullable column with
no generation (confirmed via `information_schema` on both sides) -
neither this port nor the pre-existing `EditPurchaseService`/
`CancelPurchaseService` write it, matching the original function
bodies, which never assign to it either (it's a side effect of the
Postgres column definition, invisible to the functions' own SQL).
Left as a disclosed, inherited gap, not silently patched.

`update_quick_purchase`'s original temporarily disables two named
Postgres triggers on `inventory_ledger`
(`trg_inv_ledger_no_delete`/`trg_inv_ledger_no_update`) so it can
delete and rewrite that purchase's ledger history; neither trigger
exists in the MySQL schema (confirmed via the table's migration
file), so there was nothing to disable/re-enable - the DELETE just
runs directly. Another disclosed, inherited gap (the append-only
protection itself didn't carry over), not something this port adds
a MySQL-side replacement for.

Also reproduced faithfully: `update_quick_purchase`'s tracked-entry
(IMEI/serial) loop does NOT read `warranty_start_date`/
`warranty_end_date` off the incoming entry at all (unlike
`create_quick_purchase`, which does) - it unconditionally applies
the product's `warranty_duration_months` default whenever one
exists. Confirmed directly from the fetched Postgres source, not an
oversight.

Live-verified end to end with synthetic shop/supplier/product/
account data only (a dedicated shop, two suppliers including one
literally named "Opening Stock", a bulk/quantity product, an
IMEI-tracked product, an expiry-tracked product, two accounts):
`create_quick_purchase` correctly computed totals (lines + other
charges - overall discount), created purchase_items/stock_items/
stock_movements, created an inventory_batches + ledger row for the
expiry product (running_balance confirmed via SQL), recomputed the
paying account's balance correctly via the Transaction-event chain,
refused a missing expiry date on an expiry-tracked product, forced
full/no-payment behavior for the "Opening Stock" supplier even when
a large payment split was supplied, returned the SAME purchase id on
a repeated call with the same `idempotency_key`, and refused a
non-member user. `update_quick_purchase` correctly reversed the old
payment (account balance restored), applied the new payment to a
different account, recalculated totals/date, replaced all
line/stock data, refused once a stock item from the purchase was
marked sold, refused once an ledger row for an expiry-tracked
purchase showed `quantity_out > 0`, refused on a cancelled purchase,
and errored "Purchase not found" for a nonexistent id. The entire
synthetic shop (purchases, items, stock_items, stock_movements,
inventory_batches/ledger, accounts, suppliers, products, roles,
active-shop pointers, tokens) and all test users were deleted
afterward, confirmed via direct SQL counts.

### RPC backlog (4 of 92 distinct frontend RPC names — NOT yet ported)

Session update (2026-12-16, later still): ported and live-tested
`audit_imei_integrity` and `search_imei_diagnostics` (64 of 92 now
wired). New service: `app/Services/Audit/ImeiIntegrityAuditService.php`.
`audit_imei_integrity` scans every stock_item in the caller's active
shop against a fixed set of 13 integrity rules (duplicate IMEIs,
missing/dangling/archived variant links, IMEI format issues,
status/sale-link inconsistencies) and suggests an action per broken
row; `search_imei_diagnostics` runs that same audit and returns the
rows (with live product/variant/purchase/sale joins) matching one
normalized IMEI. Both gated to `Authz::isManager()`.

Verified against real data for the Mobile Dokan Shop: `total_stock_items`
(1500) matched the real count exactly; of 132 real rows flagged
broken, 130 were `status_sold_but_no_sale_id` - independently
confirmed via a direct SQL count of `stock_items` with
`status='sold' AND sale_id IS NULL`, which also returned exactly 130 -
plus one real `status_in_stock_but_has_active_sale` and one real
`status_sold_but_sale_cancelled`. Note: this real dataset has no
stock actually tracked by IMEI (`imei1`/`imei2` are `NULL` on every
row, even for the one product configured with `track_type='imei'`),
so `search_imei_diagnostics`' matching logic itself could only be
exercised against a non-matching real IMEI (correctly empty) rather
than a genuine hit - documented honestly rather than claimed as fully
verified. Authorization correctly denied for a non-manager user.

Session update (2026-12-16, later still): ported and live-tested
`get_account_period_summary` (62 of 92 now wired). New service:
`app/Services/Reports/AccountPeriodSummaryService.php`. Two modes,
both faithful to the original: given an `_account_id`, reuses the
already-ported-and-verified `AccountStatementService::openingBalance()`
(from `get_account_opening_balance`, an earlier phase) plus that
account's active-transaction inflow/outflow in range; given no
account, aggregates across every account in the caller's active shop
- preserving a real edge case in the original rather than tightening
it: if the caller has no active shop set at all, the original's
`(v_shop IS NULL OR a.shop_id = v_shop)` filter becomes a no-op and
sums across every account in every shop, so the port does the same
rather than throwing or scoping more strictly. Verified against real
data for Aug 1 - Dec 16, 2026: both the single-account and shop-wide
inflow/outflow matched independent SQL sums exactly (single account:
32,500/31,500; shop-wide: 936,765/883,259).

Session update (2026-12-16, later still): ported and live-tested
`get_monthly_profit_trend` (61 of 92 now wired). New service:
`app/Services/Reports/MonthlyProfitTrendService.php`. Builds a
calendar-month series from `_start_date` through the current
Asia/Dhaka month (reusing the existing `BdDate::today()` helper from
an earlier phase, the Laravel equivalent of the original's
`bd_today()`), with per-month revenue (confirmed sales), COGS (sale
line cost net of any `cogs_reversal` from completed, non-deleted
returns), and expenses. Note: this RPC's own Postgres source has no
authorization check in its body at all - ported with none either.
Verified against real sales/expense data for Aug-Dec 2026: August
revenue (৳159,350) and September expenses (৳60,057) both matched a
direct independent SQL sum exactly; months with real sales
(Aug-Oct) correctly showed nonzero revenue/COGS, and months with only
expense activity (Nov-Dec) correctly showed zero revenue/COGS but
real expense totals.

Session update (2026-12-16, later still): ported and live-tested
`list_shop_products` (60 of 92 now wired). New service:
`app/Services/Catalog/ShopProductListService.php`. Note its
authorization check is deliberately narrower than almost every other
RPC in this app: the original only checks for the *existence* of any
`user_shop_roles` row for (caller, shop) - no `status = 'active'`
filter and no `super_admin` bypass. Ported with the same raw
existence check rather than `Authz::isShopMember()`, which requires
an active status and would incorrectly reject a caller the real
Postgres function allows. Verified this exact asymmetry live: a test
user with a `suspended` shop role was correctly still authorized and
got real product rows back (with real category/brand names joined
in), matching the original's behavior precisely.

Session update (2026-12-16, later still): ported and live-tested 2
more - `get_expiry_monitor`, `get_expiry_monitor_summary` (59 of 92
now wired). New service: `app/Services/Inventory/ExpiryMonitorService.php`,
built on the same per-batch status computation as the Postgres view
`v_batch_expiry_status` (active `inventory_batches` with an expiry
date, for `has_expiry` products only: `quantity_on_hand` from the
ledger, and a fresh/nearing_expiry/return_now/expired status from
days-remaining vs. per-product, falling back to per-shop, falling
back to a hardcoded default, alert/return-window day thresholds).

**Bug found and fixed before committing** (caught via a tinker sanity
check against known dates, before even hitting the RPC): the initial
days-remaining calculation compared `Carbon::now('Asia/Dhaka')->startOfDay()`
against `Carbon::parse($expiry_date)->startOfDay()` (parsed in the
app's default timezone) - a 6-hour UTC/Dhaka offset between the two
midnights produced a *fractional* day count (e.g. `4.25` instead of
`4`), which would have put every batch right at a status threshold
one day off from correct. Fixed by re-parsing "today" through a plain
date string with no timezone attached, matching how the DATE-typed
`expiry_date` column is parsed, before diffing.

Verified: only one real expiry-tracked batch exists in `ktms_test`,
and its real `quantity_on_hand` is correctly `0` (already fully sold
out), so both RPCs correctly return empty/zero against it - confirmed
this is a real-data fact via a direct ledger sum, not a query bug.
Since that left none of the 4 status branches exercised by real data,
built a temporary synthetic product with 4 batches (one per status,
chosen via its own `expiry_alert_days=100`/`supplier_return_window_days=5`
so all 4 branches are reachable) and confirmed each one computed the
exact expected status, `days_remaining`, and `expiry_date ASC`
ordering, plus `get_expiry_monitor_summary`'s per-status counts and
stock-value sums - all fully cleaned up afterward.

Session update (2026-12-16, later still): ported and live-tested 2
more - `get_organization_overview`, `get_organization_shop_summary`
(57 of 92 now wired). New service:
`app/Services/Admin/OrganizationOverviewService.php`. Both are
super_admin/organization_manager/any-global-role dashboard RPCs over
org-wide shop/user/product/customer/supplier/inventory counts, a
computed health status (critical/warning/healthy from shop-without-
admin and suspended-shop counts), and (for the overview) the last 15
audit-log rows touching shop/user/role entities. Verified against
real data for the single real shop in `ktms_test`: shop/user/product/
customer/supplier counts all matched independently-verified real
totals exactly (532 products, 83 customers, 21 suppliers, 2 active
shop admins); health status correctly `healthy` (one active shop with
an admin, nothing suspended); `recent_activity` correctly empty since
none of this dataset's 1509 real audit-log rows match the
entity_type/action filter (confirmed this is a real-data fact, not a
query bug, with a direct count query); authorization correctly denied
(`{"error":{"message":"forbidden"}}`) for an authenticated user with
no global role at all.

Session update (2026-12-16, later still): ported and live-tested 3
more - `inv_list_current_stock`, `inv_list_movements`,
`inv_stock_valuation` (55 of 92 now wired). New service:
`app/Services/Inventory/InventoryStockQueryService.php`. All three
are built on the same per-product aggregate the original Postgres
view `v_inventory_current_stock` computes (count of `in_stock` stock
items per product, plus `AVG(NULLIF(cost_price, 0))` as the average
unit cost) - ported as a shared private `currentStockRows()` helper
reused by all three RPCs rather than three separate queries, mirroring
how the three originals all select from the one view. Verified
against real data for the Mobile Dokan Shop: `inv_stock_valuation`'s
`total_units` (627) matched a direct count of real `in_stock` rows
exactly, and `product_count` (532) matched the shop's real total
product count exactly (including zero-stock products, which the
LEFT JOIN LATERAL in the original view also includes with
`available_stock=0`); `inv_list_current_stock`'s stock-status filter
and pagination/total_count returned correct real rows;
`inv_list_movements` returned real `inventory_ledger` rows including
one from this session's own earlier testing, correctly ordered newest
first.

Session update (2026-12-16, later still): ported and live-tested 5
more read-only purchase-return/supplier RPCs - `pur_list_returns`,
`pur_return_detail`, `pur_returnable_products`, `pur_purchase_summary`,
`pur_supplier_purchases`. New service:
`app/Services/Purchasing/PurchaseReturnQueryService.php`. Note the two
different authorization-denial styles in the originals, both
preserved exactly: `pur_list_returns`/`pur_return_detail`/
`pur_returnable_products` silently `RETURN` an empty/null result for
an unauthorized caller, while `pur_purchase_summary`/
`pur_supplier_purchases` `RAISE EXCEPTION 'permission denied'` -
verified both paths live with a non-shop-member test user (empty
array from the first group, `{"data":null,"error":{"message":"permission
denied"}}` from the second). Verified against real data: 24 real
purchase returns for the Mobile Dokan Shop, with `pur_list_returns`'s
pagination/total_count, search and date-range filters all correct;
`pur_return_detail`'s nested items/replacements JSON matching a real
posted return; `pur_returnable_products`' purchased/returned/in-stock
quantity math against a real supplier; `pur_purchase_summary`'s
order/return counts and net_purchase arithmetic (1,495,527 -
28,545 = 1,466,982) against the shop's full real purchase history.
The still-unported `pur_cancel_return`, `pur_post_product_return`,
`pur_post_return` are real mutations (post/cancel a return, adjust
inventory and supplier balances) and are deliberately left for a
dedicated, carefully-verified pass rather than rushed through here.

Session update (2026-12-16, later still): ported and live-tested 2
more - `get_purchase_edit_lock_info`, `get_sale_items_for_return`. New
services: `app/Services/Purchasing/PurchaseEditLockInfoService.php`,
`app/Services/Sales/SaleItemsForReturnService.php`. The second one's
original Postgres function allocates an invoice's discount across its
line items proportionally (by line total, ordered `total DESC, id
ASC`), with the last item absorbing whatever rounding remainder is
left so the sum of every line's `calc_total` always equals the
invoice's exact `total_amount` - ported as the same
window-function-shaped arithmetic (first pass computes every
non-last item's rounded proportional discount and accumulates their
allocated total; the last item gets `invoice_net - sum_of_others`
instead of its own proportional share). Verified against a real
3-item sale with a real discount (`৳470` off a `৳2200` subtotal,
`total_amount ৳1730`): each item's `calc_total` matched hand
recomputation of the same formula exactly (629.09 + 511.14 + 589.77 =
1730.00, zero rounding drift). Note: this RPC's own Postgres source
has no authorization check at all in its body (no `auth.uid()` check,
nothing) - ported faithfully with none either, rather than adding one
that wasn't in the original.

Session update (2026-12-16, later still): ported and live-tested 3
more - `list_organization_users`, `list_shop_role_templates`,
`list_shop_staff`. New service: `app/Services/Admin/StaffDirectoryService.php`.
All three are read-only and, matching the Postgres originals exactly,
return an **empty array, not an error**, when the caller lacks the
required role - verified with a non-privileged authenticated test user
(`{"data":[],"error":null}` on both `list_organization_users` and
`list_shop_staff`), then again with a real super_admin returning real
rows for both. Note: the Postgres originals also silently return empty
when `auth.uid()` is literally null (anonymous request), but that path
is unreachable here since `/api/db/rpc/{name}` already sits behind
`auth:sanctum` for every RPC (a pre-existing route decision from an
earlier phase, not introduced by this port) - an unauthenticated
request gets Laravel's standard 401 before ever reaching the
dispatcher.

Session update (2026-12-16, later): ported and live-tested 6 more -
`archive_customer`, `restore_customer`, `archive_supplier`,
`restore_supplier`, `archive_product`, `restore_product`. New service:
`app/Services/Admin/ArchiveRestoreService.php`. Deliberately preserves a
real inconsistency in the originals: customer/supplier allow
super_admin OR shop_admin/manager, but product allows ONLY an explicit
shop_admin role for the shop - the Postgres source for archive_product/
restore_product calls `has_shop_role()` with no `is_super_admin()` OR,
unlike every other variant. Verified against real data: a super_admin
with no shop role was correctly refused on `archive_product` ("Not
authorized") but succeeded immediately on `archive_customer`/
`archive_supplier`; granting that user an explicit `shop_admin` row for
the shop then made `archive_product`/`restore_product` succeed too. All
six round-tripped correctly (archived then restored back to `active`)
against real `ktms_test` rows.

Session update (2026-12-16): ported and live-tested 7 more against real
migrated local-MySQL data — `get_customer_balance`, `list_customers_with_balance`,
`get_supplier_balance`, `list_suppliers_with_balance`, `get_shop_settings`,
`log_access_denial`, `mark_password_changed`. New services:
`app/Services/Party/{Customer,Supplier}QueryService.php`,
`app/Services/Shop/ShopSettingsService.php`, `app/Services/Audit/AccessLogService.php`.

**Bug found and fixed while porting `list_suppliers_with_balance`:** since
`balance` is a computed-per-row value, not a DB column, applying SQL
`LIMIT/OFFSET` *before* computing+sorting by balance returns the wrong
page (verified wrong against real data: sorting by `balance DESC` with
`limit=5` returned 5 zero-balance rows while a supplier with balance
70000 existed). Fixed by fetching *all* matching rows, computing balance
for each, sorting in PHP, and only then slicing to the requested
offset/limit — mirroring exactly what the original Postgres function's
CTE does (computes `balance_val` in the CTE, `ORDER BY` it, `LIMIT` after).
Any other paginated list RPC ported later whose sort can include a
computed (non-column) field needs the same care — check this before
assuming SQL-level pagination is safe.

All 92 of 92 distinct frontend-called RPC names are now ported and
wired in `RpcDispatcher`. The "clean `{"error": {"code":
"NOT_IMPLEMENTED"}, "status": 501}`" fallback described above is no
longer hit by anything the frontend actually calls — it remains in
place only as a safety net for any RPC name not yet accounted for.

Session update (2026-12-20, later still): ported and live-tested
`pur_post_return`, `pur_cancel_return`, and `pur_post_product_return`
(91 of 92 RPCs now ported — only `repair_variant_colors_for_product`
remains). New services: `app/Services/Purchasing/PurPostReturnService.php`,
`app/Services/Purchasing/PurCancelReturnService.php`,
`app/Services/Purchasing/PurPostProductReturnService.php`, and a small
shared `app/Services/Purchasing/PurNextNumberService.php` (port of
`pur_next_number()`, used by both of the post-return services so the
`pur_number_counters` upsert logic isn't duplicated a third time).

`pur_post_return` disambiguation: the live Postgres schema actually
has TWO overloads of this function (5-arg and a newer 6-arg one adding
an optional `_purchase_id`). Grepping the frontend repo
(`dokan-managment`, `src/components/inventory/ReturnBatchDialog.tsx`
and `src/hooks/usePurchasing.ts`) confirms every call site passes
exactly the 5-key argument shape and never `_purchase_id` — Postgres's
overload resolution picks the candidate needing the fewest defaulted
parameters for a named-argument call, so a 5-key call always resolves
to the simpler overload. Only that one was ported; the 6-arg overload
is unreachable from the actual frontend and was left alone.

`pur_cancel_return` reverses a posted return: restores returned
stock_items to `in_stock` (but only ones still in `returned` status —
a unit already moved on some other way is silently skipped, matching
the original's own guard, not "fixed" into an error), logs a
`purchase_return_reversal` movement for each regardless, deletes any
untouched replacement stock_items outright (refusing the whole cancel
if any replacement unit was already sold/moved — exactly like the
original's EXISTS guard), reverses any cash refund via a brand-new
debit `Transaction` (never voiding/touching the original credit
transaction — matching the original exactly), and appends `_reason`
to the return's existing `reason` text rather than replacing it
(`COALESCE(reason,'') || COALESCE(' | Cancelled: ' || _reason, '')`,
including that a NULL reason appends nothing at all).

`pur_post_product_return` is the larger "customer-facing" return flow:
validates returnable quantity (purchased so far from this supplier
minus already-posted returns for this supplier/product), picks stock
to return either from explicit `stock_item_ids` (no supplier check at
all — the caller named exact units) or by auto-picking the oldest
in-stock units from purchases of THIS supplier (an asymmetry in the
original, reproduced exactly, not reconciled), creates any replacement
stock (bulk or IMEI/serial-entry), and settles the net
return-value-minus-replacement-value either as supplier credit, a cash
refund (capped by the supplier's pre-existing outstanding payable
unless the caller explicitly asks for more), or a negative credit (the
shop owes the supplier) when the replacement is worth more. Reproduced
faithfully: replacement stock_items never get `warranty_start_date`/
`warranty_end_date` set regardless of the product's
`warranty_duration_months` (confirmed directly from the fetched
source — a real difference from `create_quick_purchase`/
`update_quick_purchase`, which do set warranty defaults on their own
tracked entries), and a `purchase_return_items` row only ever stores
ONE representative `stock_item_id` even when its `quantity` is greater
than 1 (all picked units still get their own `stock_movements` row and
status flip — just not their own individual reference on the return
line). Idempotency uses the same explicit check-then-return pattern
(and carries the same disclosed, inherited missing-unique-index
caveat) as `create_quick_purchase`.

Live-verified against a dedicated synthetic shop (a supplier, a
quantity-tracked product, an IMEI-tracked product, a pre-existing
purchase with 10 bulk + 3 IMEI in-stock units, and a cash account):
`pur_post_product_return` correctly computed return/replacement/net
values for a plain credit_due return, a cash_refund return (account
balance recomputed via the Transaction-event chain, confirmed via
SQL), an explicit-`stock_item_ids` IMEI return, a replacement line
with IMEI entries (confirming the negative-credit "shop owes supplier"
math and the no-warranty-fields behavior), the over-quantity guard,
and the invalid-condition guard; cashier (non-manager/admin) access
was correctly refused. `pur_cancel_return` correctly reversed a posted
cash-refund return (stock restored, a new debit transaction added
without touching the original credit transaction, account balance back
to its pre-refund value, reason text appended) and correctly refused a
second cancel of an already-cancelled return and a nonexistent return
id. `pur_post_return` (tested with `allow_negative_stock` temporarily
enabled on the test product, since this RPC's ledger-based flow needs
prior ledger history that this quick synthetic setup didn't seed)
correctly recorded an `inventory_ledger` movement, a
`purchase_return_items` row with its `ledger_id`, and decremented
`supplier_purchase_balances.purchase_total`; empty-items and
non-manager-access guards were also verified. All synthetic data
(shop, users, roles, tokens, supplier, products, accounts, purchase,
purchase_items, stock_items, stock_movements, purchase_returns/items/
replacements, inventory_ledger, supplier_purchase_balances,
transactions, audit_logs, rpc_error_logs) was deleted afterward,
confirmed via direct SQL counts.

The one remaining RPC, `repair_variant_colors_for_product`, is an
extremely large, multi-step function (variant_groups, cross-table
color-sourcing from product_variants/stock_items/sale_items/
stock_movements, dry-run preview JSON, relinks across 4 tables per
color group) whose full source was already fetched earlier in this
project's effort; it is deliberately left for a dedicated, carefully-
verified pass rather than rushed through here.

Session update (2026-12-21): ported and live-tested
`repair_variant_colors_for_product` — **all 92/92 frontend RPCs are
now ported.** New service: `app/Services/Inventory/
RepairVariantColorsForProductService.php`. This is a maintenance/
repair tool, not part of any normal transaction flow: for a given
product it walks every distinct (ram, storage) "variant group" found
either in product_variants or in variant_groups rows, and for each
group finds every distinct color appearing across 4 independent
sources (product_variants.color, stock_items.color, sale_items'
resolved color via its stock_item/variant, stock_movements' resolved
color the same way). For each color it either reactivates an archived
product_variants row, inserts a brand-new active one, or leaves an
existing active one alone, then relinks any stock_items/
purchase_items/sale_items/stock_movements rows pointing at a
*different* variant in the same group over to the correct one —
consolidating duplicate variant rows without ever deleting them.

Two genuine quirks were confirmed from the fetched Postgres source and
reproduced exactly, not "fixed": (1) a dry-run preview of a color that
would need a brand-new variant never estimates its relink counts
(the original sets the target id to NULL in dry-run before insert,
and the relink-counting block is gated on target-id-not-null), while
an existing/reactivated color's relink counts ARE estimated even in
dry-run; (2) the sale_items/stock_movements relink steps have no
color filter at all — they unconditionally resync any sale_item or
stock_movement in the group whose variant_id differs from its own
linked stock_item's variant_id, and this runs once per color
iteration in the group (idempotent after the first fix, so a dry-run
preview that never actually fixes anything can double- or triple-count
the same mismatched row across colors, while a real run typically
only counts it once since the first iteration already corrects it).
Authorization is `Authz::isManager()` only (no shop_id parameter is
taken at all — matching the original's `is_manager(auth.uid())`,
itself scoped to the caller's current active shop).

One implementation pitfall worth noting for future work in this
codebase: Eloquent's `Collection::merge()` keys items by the model's
primary key, so merging two Eloquent collections built from
`selectRaw()`-only aggregate queries (no `id` column selected) can
silently collapse or drop rows — the fix was to iterate both result
sets into a plain keyed array by hand instead of calling `merge()`.

Live-verified against a dedicated synthetic shop/product (two
duplicate active "Black" variants, two duplicate archived "Blue"
variants, no "Red" variant at all, plus stock_items/purchase_items/
a sale_item/a stock_movement deliberately linked to the "wrong"
duplicate or to a mismatched variant): dry-run correctly reactivated
nothing yet but previewed `will_reactivate: ["Blue"]`,
`will_insert: ["Red"]`, and the asymmetric relink-count preview
described above; the real run correctly reactivated the oldest Blue
variant, inserted a new active Red variant, relinked every stock/
purchase/sale/movement row to its correct canonical variant (confirmed
via direct SQL on every affected row), left the duplicate variant rows
untouched (never deleted, matching the original), and wrote an
`audit_logs` row with accurate counts and the caller's shop_id
auto-filled via `BelongsToShop` (matching the original's own
`shop_id DEFAULT current_shop_id()` column default, since the
original INSERT omits shop_id too). A second real run confirmed full
idempotency (every count zero, nothing left to fix). Cashier
(non-manager) access was correctly refused, and a nonexistent product
id correctly produced a zero-groups, no-op result. All synthetic data
was deleted afterward, confirmed via direct SQL counts.

## Major scope discovery (2026-12-16): Supabase Edge Functions

While designing the actual `client.ts` shim (previously deferred - see
below), found that the frontend calls `supabase.functions.invoke(name,
...)` from **17 files**, hitting **9 distinct Edge Functions**:
`sign-in-with-identifier`, `activate-shop-admin`, `create-shop-staff`,
`create-shop-with-admin`, `create-user`, `fresh-stock-reset`,
`manage-organization-user`, `manage-shop-staff`, `send-sms`,
`update-shop-settings`. (`sms-reminder-cron` is also an edge function but
is invoked by Supabase's own pg_cron, not the frontend - see "Scheduled
jobs" note below.)

**This was not previously inventoried anywhere in this project's Phase 6
planning** - all prior work covered `.from()/.rpc()/.auth.*/.channel()`
only. Edge Functions are a *third* Supabase surface the frontend depends
on, separate from both the Postgres RPCs and PostgREST table access, and
they contain real server-side business logic (user/shop provisioning,
portal-aware login, SMS sending) that has to be ported too, not just
proxied.

The full function list on the Supabase project (18 total, `list_edge_functions`),
including a few not called directly from this frontend (likely called by
other functions, or truly unused): `manage-organization-user`,
`create-user`, `manage-shop-staff`, `send-shop-invitation`,
`fresh-stock-reset`, `update-shop-settings`, `manage-shop-lifecycle`,
`manage-shop-admin-lifecycle`, `sign-in-with-identifier`,
`sms-reminder-cron`, `verify-current-password`, `create-organization-user`,
`create-shop-staff`, `activate-shop-admin`, `create-shop-with-admin`,
`cancel-shop-invitation`, `send-sms`, `reset-shop-admin-password`.

**Ported so far:** `sign-in-with-identifier` - this is the *real* login
flow (PortalLoginForm.tsx calls this, not a plain `auth.signInWithPassword`):
validates email-or-BD-mobile + password, enforces portal (admin vs shop)
match against the account's role class, checks account status
(suspended/disabled/pending), checks whether every one of a shop-only
user's shops is suspended, checks invitation expiry for accounts still on
a temp password, and records the login. Ported as
`app/Services/Auth/PortalLoginService.php`, dispatched via the new
generic `app/Http/Controllers/Api/EdgeFunctionController.php` at
`POST /api/functions/{name}` (same dispatch-by-name pattern as
`RpcDispatcher`, deliberately public/no-auth-required at the route level
since login itself has to go through it, matching the originals'
`verify_jwt: false` config - each function is responsible for checking
the caller's own identity/role itself, same as the Deno originals did).
Verified against real auth tables (profiles/users/global_roles/
user_shop_roles/shops/welcome_emails) with a throwaway test account:
correct creds+matching portal (200 + token), correct creds+wrong portal
(403 + `portalMismatch`), wrong password (401, generic message - doesn't
leak account existence), invalid portal value (400), and BD-mobile-number
login resolving to the right email (200). Test account cleaned up after.

Also added while building this: `Authz::ORG_ROLES` (which `global_roles`
values count as an Organization-portal identity, mirrors the edge
function's own `ORG_ROLES` set and `src/lib/permissions.ts`), and
`AuthController::changePassword` (`POST /api/auth/change-password`) -
the port of `supabase.auth.updateUser({ password })`, which the frontend
calls directly as a GoTrue method, not as an edge function.

**All 9 frontend-called edge functions are now ported** (2026-12-16,
`kanchantelecom@738e9b0`): `update-shop-settings`, `send-sms`,
`activate-shop-admin`, `create-shop-staff`, `create-shop-with-admin`,
`manage-organization-user`, `manage-shop-staff` are full faithful ports,
each verified end-to-end against real `ktms_test` data with throwaway
test accounts (create-shop-with-admin -> create-shop-staff chained
successfully; manage-shop-staff's full suspend/reset_password/reactivate
cycle verified against real `user_shop_roles` rows). `create-user` and
`fresh-stock-reset` are ported as **always-403**, deliberately - see
`App\Services\Admin\LegacyUserRolesCheck`: both originals authorize
against a `user_roles` table confirmed (via `information_schema` on the
live Supabase project) not to exist anymore, so both are already
dead/unreachable for everyone in current production. Fixing that gate
would be new, unrequested behavior (`fresh-stock-reset` wipes
transactional data), not a faithful port.

Two real bugs found and fixed while wiring these up against real data
(neither is edge-function-specific - both were latent since whichever
earlier phase touched these tables):
- `ShopSetting` model had no `$primaryKey` override; `shop_settings`'
  real primary key is `shop_id` (there is no `id` column at all -
  confirmed via `DESCRIBE`). Every `->save()` on an existing row
  silently updated zero rows (`where id is null`). Fixed.
- `sms_logs.shop_id` is `NOT NULL` with a Postgres default of
  `current_shop_id()` in the original schema that the Laravel migration
  didn't replicate. Fixed by resolving `Authz::currentShopId($callerId)`
  explicitly in `SendSmsService` before every insert.

Remaining of the 18-function full inventory (not called from this
frontend, so not ported and not blocking anything here):
`send-shop-invitation`, `manage-shop-lifecycle`,
`manage-shop-admin-lifecycle`, `verify-current-password`,
`create-organization-user`, `cancel-shop-invitation`,
`reset-shop-admin-password`, and the `sms-reminder-cron` pg_cron job
(see its own note above - a scheduler task, not an HTTP-dispatch one).

## client.ts dual-mode shim: built and verified (2026-12-16)

The frontend half of Phase 6 - previously just a reverse-engineered
design, nothing written - is now real code, committed and pushed to
`dokan-managment` (commit `0991c80`):

- `src/integrations/supabase/laravelShim.ts` (new): a supabase-js
  compatible object (`.from()`, `.rpc()`, `.auth.*`,
  `.functions.invoke()`, `.channel()`/`.removeChannel()`) that talks to
  this Laravel backend's `/api/db/query`, `/api/db/rpc/{name}`,
  `/api/functions/{name}`, and `/api/auth/*` endpoints instead of
  Supabase Cloud. The query builder covers every filter/order/embed/
  count/head form actually used in this codebase (see the
  `QueryExecutor` fixes above - this shim is what exercises them).
  `auth` matches the *real* login path: `functions.invoke
  ('sign-in-with-identifier')` then `setSession()` - not a plain
  `signInWithPassword()`, since that's not what `PortalLoginForm.tsx`
  actually calls. `channel()` is a polling fallback (6s interval) - every
  real `.channel().on('postgres_changes', ..., cb)` usage in this app
  just invalidates a react-query key on any event, ignoring the payload,
  so polling is a faithful, much simpler substitute for a real
  websocket/broadcast layer, which this port deliberately does not
  build.
- `src/integrations/supabase/client.ts` (edited): added a dual-mode
  switch gated on `import.meta.env.VITE_API_BASE_URL`. Unset (the
  current production state) -> the original real Supabase client,
  byte-identical, nothing changes. Set -> `supabase` becomes the shim
  above instead. This keeps the live site completely unaffected while
  making the switch mergeable right now. Note: this file is
  Lovable-"automatically generated" and may get silently regenerated,
  which would just revert the switch back to Supabase-always - harmless,
  by design, re-apply the same two-line change if it happens.

Verified against the real Laravel backend running locally
(`php artisan serve`) with a throwaway test user via a small Node
smoke test (not committed - ad hoc, in `/tmp`): unauthenticated
`from()`/`rpc()` correctly surface 401 as `{data:null, error}` (found +
fixed a bug where a raw framework error body with no `error` key
passed through unwrapped, which `if (error) throw error` callers would
have silently treated as an empty success); full login round-trip
(`functions.invoke('sign-in-with-identifier')` -> `setSession()` ->
`getSession()`) returns a real session with the real user attached; an
authenticated `from('customers').select()` returns real rows;
`rpc('get_shop_settings')` on a shop with no settings row correctly
returns `{data: null, error: null}` (found + fixed a second bug: `??`
treated an intentionally-null `data` value as absent and double-wrapped
the whole response body as `data` instead); `onAuthStateChange` fires
`INITIAL_SESSION`; `signOut()` clears the session. Full project
`tsc --noEmit` passes.

**Not yet wired through this shim / still open:** the other 8
ported-pending edge functions above (clean 501s through this shim, same
as through the backend); the ~55 backlog RPCs; no real frontend *page*
has been smoke-tested yet (only direct shim calls against raw tables/
RPCs/functions) - that needs an actual `npm run dev` with
`VITE_API_BASE_URL` set, clicking through login/dashboard/a POS sale/a
report, before Phase 6 can be called done.

**Scheduled jobs note:** `sms-reminder-cron` is not reachable from the
frontend at all - it is invoked by Supabase's own pg_cron on a schedule,
sending SMS reminders. Porting it is a "replicate a cron job on the new
server" task (Laravel's own scheduler, `routes/console.php` /
`app/Console/Kernel.php`), not a `client.ts`/`EdgeFunctionController`
concern - don't try to wire it through the HTTP dispatch path above.

## What's explicitly NOT done yet (next session's work)

1. **The frontend `client.ts` shim itself.** Everything above is the
   *backend* half. Nothing in `dokan-managment` has been touched (by
   design — it's a separate, read-only-reference repo this session).
   The shim needs to implement, against `/api/db/query` and
   `/api/db/rpc/{function}`:
   - the chainable builder (`.from(table).select(...).eq(...)...` must
     accumulate into one query spec and fire the HTTP request only
     when awaited/`.then()`'d, matching supabase-js's thenable
     builder pattern)
   - `.auth.signInWithPassword/signOut/getUser/getSession/
     onAuthStateChange/updateUser/resetPasswordForEmail/setSession`,
     backed by the existing Sanctum `AuthController` (`/api/auth/*`,
     built in Phase 2) — token storage needs to replicate
     `persistSession`/`autoRefreshToken` behavior the frontend relies on
   - `.channel()`/`postgres_changes` realtime — no Laravel websocket
     layer exists yet; a polling-based fallback (re-`select` on an
     interval) is the pragmatic choice for the 3 files that use it,
     since Supabase's realtime protocol itself isn't being ported
2. **No automated test suite** — everything above was verified with
   manual `curl` calls against a local MySQL copy of real (migrated)
   production data. No PHPUnit feature tests exist yet for `/api/db/*`.
3. **Embedded-select column pruning edge case**: when a `select` string
   names specific plain columns *and* an embed in the same call (e.g.
   `select('id, accounts(name)')` without `*`), `QueryExecutor::doSelect()`
   does not currently guarantee the embed's FK column is included in the
   base fetch unless it was explicitly listed. Not yet hit in testing;
   worth a defensive fix before relying on it broadly.
4. **Realtime semantics are not equivalent** to Postgres's native
   `postgres_changes` (push vs. poll) — this is a known, accepted gap,
   not a bug to "fix" within this architecture.

## How to point the frontend at this backend (for the next session)

1. Build the shim at `src/integrations/supabase/client.ts` per the
   "NOT done yet" section above. Keep the exported name `supabase` and
   the same method surface so no other file needs a single-character
   change.
2. Add a frontend env var for the API base URL (e.g.
   `VITE_API_BASE_URL`), defaulting to this Laravel app's `/api` root
   — `http://127.0.0.1:8765/api` for local testing against `php
   artisan serve`, or `https://dokan.kanchantelecom.com/api` once
   deployed (Phase 7).
3. For local end-to-end testing before touching the real frontend repo:
   - `service mariadb start` (or `mysqld`), `pg_ctlcluster 16 main
     start` if also testing the migration command
   - `php artisan serve --host=127.0.0.1 --port=8765` from
     `kanchantelecom/`
   - Confirm `ktms_test` (local MySQL) has data via Phase 5's
     `migrate:from-supabase` command (see `docs/data-migration-guide.md`)
   - Mint a Sanctum token for a real migrated user via `php artisan
     tinker` (`App\Models\User::first()->createToken('test')
     ->plainTextToken`) to smoke-test `/api/db/query` and `/api/db/rpc/
     {function}` directly with `curl` before wiring the real frontend
     to it — this is exactly how this session's testing was done, and
     is faster than booting the full Vite dev server for each check.
4. Once the shim is built, run the actual `dokan-managment` dev server
   against this backend and exercise real pages (login, dashboard,
   POS sale, a report) before assuming parity — this session validated
   the API layer in isolation, not the React app consuming it.

## Why this design over rewriting all 163 files

- **Satisfies "nothing may change"** at the strongest level: the
  frontend's business logic, component structure, and call sites are
  byte-identical to the Supabase version. Only the transport underneath
  `supabase.from()/.rpc()` changes.
- **Embedded selects work without 83 sets of Eloquent relation
  methods.** `RelationResolver` resolves `belongsTo`/`hasMany` purely
  from the cached FK constraint dump (`.schema_raw/constraints.txt`,
  204 FK lines) at request time, so no model needs hand-written
  `hasMany()`/`belongsTo()` definitions to support `.select('*,
  related(...)')` — the exact pattern the frontend already uses.
- **Shop isolation carries over for free.** Every generic query goes
  through `TableModelMap` to the table's real Eloquent model when one
  exists, so the existing `ShopScope` global scope and `BelongsToShop`
  auto-fill-on-create apply automatically — exactly like the original
  Postgres RLS did, with zero new authorization code in the generic
  query layer itself.
- **The ~62-RPC gap is explicit, not silent.** A `501
  NOT_IMPLEMENTED` is immediately visible in the browser network tab
  and in server logs, unlike a query that silently returns wrong or
  empty data.

## Frontend smoke testing (2026-12-21) — first real `npm run dev` pass

With the RPC backlog complete (92/92), started real frontend smoke
testing: `npm run dev` in `dokan-managment` with `VITE_API_BASE_URL`
set to the local Laravel server. The sandboxed browser pane available
in this session could not reach the container's own localhost (no dev
server on that surface), so this pass was done at the HTTP/API layer —
exercising the exact request shapes the shim sends for login, the
dashboard's `.from()` queries, and several report RPCs — rather than a
pixel-level rendered-page check. Two real, pre-existing bugs were
found and fixed this way (neither was part of the 92-RPC backlog
itself, since both predate it / sit beside it):

1. **`laravelShim.ts`'s `rpc()` was not chainable.** Real supabase-js's
   `rpc()` returns a `PostgrestFilterBuilder`, so a caller can chain
   `.order()`/`.range()` before awaiting it — and
   `ProfitSummaryReport.tsx` does exactly this via `fetchAllRows`,
   which calls `.range()` on `supabase.rpc(...).order(...)`. The
   shim's `rpc()` was a plain `async` function returning a bare
   Promise, so `.order()` on it threw a TypeError at runtime -- this
   page was completely broken despite every RPC behind it working
   correctly in isolation. Fixed by replacing it with a
   `LaravelRpcBuilder` class (same thenable-builder pattern already
   used for `.from()`/`LaravelQueryBuilder`) that applies
   `.order()`/`.range()`/`.limit()` client-side to the array result.
   Committed to `dokan-managment` (`f99a902`).

2. **`get_sale_items_with_cogs` was wired with the wrong argument names
   AND was missing its entire reversal computation.** The dispatcher
   read `_date_from`/`_date_to`, but the frontend (and the real fetched
   Postgres source) use `_from_date`/`_to_date` — every call was
   silently failing. Once the names were fixed, a deeper issue showed:
   the existing `ProfitSummaryReportService::saleItemsWithCogs()` was a
   plain join that never computed the original's sales-return-reversal
   adjustments (`returned_quantity`, `revenue_reversal`,
   `cogs_reversal`, `net_cogs`, and a `calc_total`/`net_amount` already
   net of reversals) — fields the frontend explicitly depends on
   un-adjusted-a-second-time (see the comment at its call site in
   `ProfitSummaryReport.tsx`). Re-fetched the live Postgres source and
   rewrote the method to join `return_items`/`returns` (status
   'completed', not deleted) exactly as the original does. Also
   confirmed and preserved two things faithfully: the original takes
   an explicit `_shop_id` parameter and filters by it directly — it
   does **not** derive shop_id from the caller's active shop, and its
   body has no authorization/membership check at all (SECURITY
   DEFINER, no guard) — so in the live system, any authenticated
   caller can read any shop's profit figures by passing a different
   shop_id. This is a pre-existing permissiveness in the real app, not
   introduced here, and is preserved rather than "fixed" into a
   stricter check. Verified against real production-mirrored data in
   `ktms_test` (a shop with genuine completed sales returns): a sale
   item with a ৳450 revenue reversal and ৳310 COGS reversal correctly
   came back with `calc_total`/`net_amount` = 0 and `net_cogs` = 0,
   while an unrelated cancelled sale was correctly excluded. Read-only
   verification, no test data to clean up. Committed to
   `kanchantelecom` alongside this note.

Smoke testing so far covered: login via `sign-in-with-identifier`
(full session issuance verified), the Dashboard page's `.from()`
queries (sales/expenses/purchases/counts, including an embedded
`customers(name)` relation select), `list_shop_products`, and the two
endpoints behind `ProfitSummaryReport.tsx`. Not yet covered: POS sale
completion, purchase creation/edit, purchase returns, and other report
pages — continue this pass before moving to Phase 8 (Android APK via
Capacitor). If a future session gets a working browser connection to
this container (or runs on a surface where the built-in browser can
reach localhost), prefer an actual rendered-page click-through over
the API-layer approximation used here.

## Frontend smoke testing (2026-12-21, continued) — RpcDispatcher argument-wiring audit

Continued the smoke-testing pass above into a **systematic audit** of
every RPC the frontend actually calls, after the `get_sale_items_with_cogs`
bug (and, while smoke-testing POS sale completion, `complete_pos_sale`)
suggested this bug class (dispatcher arg-name mismatches, and unwrapped
`_payload` jsonb args) was likely not isolated to those two.

**Method**: fetched all 134 real Postgres function signatures from the
live Supabase project in one query; wrote a small script to walk the
frontend's `src/` tree and extract, for every `supabase.rpc("name", {...})`
call site, the real top-level argument keys actually sent; then
cross-referenced each of the 85 distinct RPC names against both its real
Postgres signature and its `RpcDispatcher.php` wiring.

**Thirteen RPCs found mis-wired and fixed this pass** (dispatcher read an
argument name that neither the real Postgres function nor the frontend
ever sends, so the field was always null/empty/missing — in several
cases a hard failure, in several more a silent no-op):

- `complete_pos_sale`, `process_return_exchange` — dispatcher passed the
  whole `{_payload: {...}}` wrapper straight into a service expecting the
  already-unwrapped inner object (`_payload` jsonb never unwrapped).
- `post_cash_transaction`, `post_expense`, `update_expense` — real pg
  params are `p_`/`_`-prefixed; the PHP services read unprefixed keys;
  dispatcher passed `$args` raw. Added `postCashTransactionArgs()` /
  `postExpenseArgs()` normalizers.
- `get_erp_sales_report` — the existing `SalesSummaryReportService` was
  built against an entirely fictitious signature and response shape that
  matched neither the real Postgres function nor `Sales.tsx`'s actual
  call. Completely rewritten as a faithful raw-SQL CTE port (see the
  class docblock for the full list of Postgres→MariaDB translations:
  `FILTER (WHERE..)` → `SUM(CASE WHEN..)`, `jsonb_agg`/`jsonb_build_object`
  → `JSON_ARRAYAGG`/`JSON_OBJECT`, `NULLS LAST` → `(expr IS NULL), expr`,
  `EXTRACT(EPOCH..)` → `UNIX_TIMESTAMP`, text columns needing explicit
  `CAST(.. AS DECIMAL)`).
- `get_cash_account_reconciliation` — the frontend's one caller
  (`AccountLedger.tsx`) sends `p_account_id`/`p_from_date`/`p_to_date`, a
  pre-existing naming mismatch in the React code itself versus the real
  pg params (`_account_id`/`_date_from`/`_date_to`); dispatcher now
  accepts all three spellings so the page actually works.
- `create_personal_ledger_transaction`, `edit_personal_ledger_transaction`
  — frontend sends the real `p_`-prefixed pg param names, but both
  services read unprefixed keys; dispatcher passed `$args`/`$payload` raw.
  Added `personalLedgerArgs()` normalizer.
- `inv_adjust_stock`, `inv_set_opening_stock`, `mark_item_damaged` — same
  raw-passthrough bug (frontend sends `_`-prefixed real pg names, services
  read unprefixed). Added a general-purpose `unprefixedArgs()` helper.
- `scrap_damaged_item` — dispatcher looked for a nonexistent
  `_damaged_item_id`; the real pg param (and what the frontend sends) is
  `_id`.
- `get_account_opening_balance` — dispatcher looked for a nonexistent
  `_as_of_date`; the real pg param (and both frontend callers) use `_date`.

All thirteen were verified end-to-end against synthetic data in
`ktms_test` (opening stock, stock adjustment, damaged-item marking and
scrapping, personal ledger transaction create/edit, account opening
balance, and — for `complete_pos_sale` and `get_erp_sales_report` — a
full POS sale and a real production-mirrored sales report run), with all
synthetic rows cleaned up afterward. `process_return_exchange`,
`post_cash_transaction`, `post_expense`, and `update_expense` were
initially fixed by direct code/signature inspection, then **also
live-tested end-to-end** in a follow-up pass: a synthetic shop/product/
stock-item/account/customer set, a `complete_pos_sale` to create a real
sale, then `process_return_exchange` against that sale (confirmed the
`return_items` row posted with the correct `revenue_reversal`/
`cogs_reversal` and the stock item correctly flipped back to
`in_stock`), then `post_cash_transaction` (confirmed the `credit`
transaction posted with the right account/amount/note),
`post_expense` and `update_expense` (confirmed the `expenses` row was
created and then correctly updated). All synthetic rows cleaned up
afterward.

The remaining ~70 RPC names were each individually checked against their
real Postgres signature and dispatcher wiring during this pass; all were
already correctly wired (several multi-arg, higher-risk ones — e g.
`edit_sale_financial`, `edit_purchase`, `collect_sale_due`,
`collect_customer_bulk_due`, `change_due_collection_account`,
`change_sale_payment_account`, `reverse_due_collection`,
`pur_post_product_return`, `pur_list_returns`, `resolve_drift_alert`,
`repair_variant_colors_for_product`, `update_quick_purchase` — were
checked individually, not just pattern-matched).

## Frontend smoke testing (2026-12-21, continued) — purchase lifecycle

Smoke-tested the purchase lifecycle end-to-end against synthetic data in
`ktms_test` (a throwaway shop/product/supplier/account set, cleaned up
afterward):

1. `create_quick_purchase` — 5 units at ৳80 unit cost, fully paid via one
   account. Confirmed the purchase posted with `total_amount=400,
   paid_amount=400, due_amount=0, status=confirmed`, and exactly 5
   `stock_items` rows were created.
2. `edit_purchase` — changed `_invoice_no` and `_notes`. Confirmed
   `invoice_no` updated to the new value while `reference_no` (a
   separate column `create_quick_purchase` alone sets) was correctly
   left untouched — not a bug, `edit_purchase` never touches it.
3. `pur_post_product_return` — returned 2 of the 5 units,
   `settlement_type: credit_due`. Confirmed the `purchase_returns` row
   posted (`status=posted, total_amount=160`), one `purchase_return_items`
   row was created, and the 2 corresponding `stock_items` flipped from
   `in_stock` to `returned`.
4. `cancel_purchase` — called against the same (now partially-returned)
   purchase. Correctly **rejected** with "Cannot cancel: 2 item(s) from
   this purchase have already been sold or returned" — the real business
   rule firing as designed, confirming the RPC's argument wiring reaches
   real logic rather than failing earlier on a missing/garbled argument.

All four RPCs confirmed correctly wired end-to-end. All synthetic rows
cleaned up afterward.

## Frontend smoke testing (2026-12-21, continued) — remaining report pages

Smoke-tested the six report/query RPCs not yet directly exercised, against
a fresh throwaway shop/product/account/stock-item set in `ktms_test`:

- `get_erp_financial_summary` — returned plausible-looking aggregate
  numbers, but they clearly spanned **every shop in the database**, not
  just the synthetic one. Investigated by pulling the real function's
  live source (`pg_get_functiondef`): the real Postgres function
  genuinely has **no `_shop_id` parameter and no shop filter in its body
  at all** (`FROM public.sales s WHERE s.status = 'confirmed' AND
  (date range)...`, no `shop_id` anywhere), and is `SECURITY DEFINER`
  with no caller/role check either. So the cross-shop aggregate is the
  real, original system's own behavior, not a bug — and
  `ErpFinancialSummaryService` (built in an earlier session) already
  has a docblock explicitly calling this out and deliberately using
  `withoutShopScope()` to preserve it. False alarm, no fix needed.
- `get_monthly_profit_trend` — my first call omitted `_start_date`
  (a mistake in the smoke test itself, not the app) and correctly
  errored; calling it with both `_shop_id` and `_start_date` (as the
  frontend's `ProfitSummaryReport.tsx` always does) returned the
  expected 12 monthly buckets, all zero for the empty synthetic shop.
  (This RPC's frontend call site uses JS object-shorthand property
  syntax for `_shop_id`, which the audit script's key-extractor missed
  — a gap in that script, not in the app; worth noting for any future
  re-run of that audit.)
- `inv_stock_valuation`, `get_account_period_summary`, `get_expiry_monitor`,
  `get_expiry_monitor_summary` — all returned correct, shop-scoped
  results on the first try (1 unit / ৳80 total value; ৳500
  opening-to-closing balance matching the funded account; empty expiry
  lists for a shop with no expiry-tracked batches).

All synthetic rows cleaned up afterward. This closes out the planned
report-page smoke-testing pass.

**Still to do**: move on to Phase 8 (Android APK via Capacitor), per the
standing plan in the claude.ai Project doc `claude/continuation-prompt.md`.

## Phase 8 — Capacitor Android scaffold (2026-12-21)

Added the Capacitor Android platform to `dokan-managment` (committed
there as `d0b3544`): `@capacitor/core`/`@capacitor/cli`/`@capacitor/android`
installed, `capacitor.config.ts` created (appId `com.kanchantelecom.dokan`,
appName "Dokan Management", `webDir: dist`), and the generated `android/`
native project added via `npx cap add android`. The web build this wraps
was produced with `VITE_API_BASE_URL=https://dokan.kanchantelecom.com`
(the production domain already named in this repo's `.env.example`) rather
than `localhost`, since a physical/emulated device can't reach the
sandbox's local Laravel server.

**This sandbox cannot assemble an actual APK.** A direct
`./gradlew assembleDebug` run failed immediately at the Gradle-wrapper
download step: `services.gradle.org` is outside this environment's network
allowlist (403 from the agent proxy), and even past that, Google's Maven
repo and the Android SDK component downloads gradle would need next are
almost certainly outside it too. This is a hard environment limitation,
not something to work around with a mirror or a manual download — none of
those hosts are reachable from here.

**To finish this on a machine with Android Studio installed:**
1. Pull the latest `dokan-managment` `main` (has the `android/` folder and
   `capacitor.config.ts` already committed).
2. `npm install`, then `npm run build` with `VITE_API_BASE_URL` set to the
   real deployed backend URL (confirm it matches wherever `kanchantelecom`
   actually ends up hosted — `https://dokan.kanchantelecom.com` is this
   repo's own stated intended domain, but confirm before shipping a real
   build).
3. `npx cap sync android` to refresh the native project's copy of `dist/`.
4. Open `android/` in Android Studio (first open will download the
   Android SDK/Gradle it needs — this is the part this sandbox can't do).
5. Build > Build Bundle(s)/APK(s) > Build APK(s) for a debug build, or set
   up signing for a release build.

Parallel validation (the other half of the originally-planned Phase 8 —
running the Laravel and Supabase backends side-by-side against the same
inputs to diff outputs) was reconsidered rather than started: given how
much of the RPC surface has already been individually verified against
real/synthetic data with hand-computed expected values (the entire 92-RPC
backlog, plus the 13-RPC argument-wiring audit, plus the smoke-testing
passes above), a dedicated parallel-run harness looked like it would
mostly re-confirm what's already been confirmed, for a large amount of new
harness-building effort. Noted here rather than silently dropped — revisit
if a specific RPC's correctness is ever called into question.
