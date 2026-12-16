# Schema conversion notes (Postgres/Supabase -> Laravel/MySQL)

Audit trail of every non-trivial judgment call made while converting the schema.

## General type-mapping rules

- Postgres `enum` type -> MySQL `enum` column (same value list). Note: adding a new enum value later requires a migration in both systems, no behavior change.
- `jsonb`/`json` -> MySQL `JSON` column.
- Postgres `ARRAY` columns -> MySQL `JSON` column (stored as a JSON array) since none of the array columns in this schema are queried relationally (no `= ANY()`/`unnest()` usage found worth a child table); flagged per-column below if any exception exists.
- `uuid` primary keys -> kept as UUID strings (CHAR(36) via `$table->uuid()`), generated application-side via Laravel's `HasUuids` trait on the model (MySQL has no built-in `gen_random_uuid()`).
- Partial/expression indexes (Postgres `WHERE` clause on index) have no MySQL equivalent before enforcing the same rule in the Laravel service layer (see per-table note + Phase 3 services).
- Any FK that referenced Supabase's internal `auth.users` table now points at this app's own `users` table instead.

## Per-table / specific notes

- **accounts_reset_snapshots**: FK `accounts_reset_snapshots_performed_by_fkey` on column(s) performed_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `performed_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **audit_logs**: FK `audit_logs_user_id_fkey` on column(s) user_id referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `user_id` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **daily_closings**: FK `daily_closings_locked_by_fkey` on column(s) locked_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `locked_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **damaged_items**: FK `damaged_items_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **due_collections**: FK `due_collections_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **expenses**: FK `expenses_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **export_history**: FK `export_history_user_id_fkey` on column(s) user_id referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `user_id` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **global_roles**: FK `global_roles_user_id_fkey` on column(s) user_id referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `user_id` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **installment_payments**: FK `installment_payments_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **inventory_movements**: FK `inventory_movements_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **mobile_banking_services**: FK `mobile_banking_services_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **personal_ledger_people**: FK `personal_ledger_people_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **personal_ledger_transactions**: FK `personal_ledger_transactions_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **personal_ledger_transactions**: FK `personal_ledger_transactions_voided_by_fkey` on column(s) voided_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `voided_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **print_templates**: FK `print_templates_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **profiles**: FK `profiles_user_id_fkey` on column(s) user_id referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `user_id` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **purchase_drafts**: FK `purchase_drafts_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **purchase_returns**: FK `purchase_returns_deleted_by_fkey` on column(s) deleted_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `deleted_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **purchases**: FK `purchases_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **reconciliations**: FK `reconciliations_adjusted_by_fkey` on column(s) adjusted_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `adjusted_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **reconciliations**: FK `reconciliations_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **returns**: FK `returns_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **sales**: FK `sales_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **shop_impersonation_sessions**: FK `shop_impersonation_sessions_actor_user_id_fkey` on column(s) actor_user_id referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `actor_user_id` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **shop_impersonation_tokens**: FK `shop_impersonation_tokens_actor_user_id_fkey` on column(s) actor_user_id referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `actor_user_id` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **shop_settings**: FK `shop_settings_updated_by_fkey` on column(s) updated_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `updated_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **shops**: FK `shops_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **sms_logs**: FK `sms_logs_sent_by_fkey` on column(s) sent_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `sent_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **stock_movements**: FK `stock_movements_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **supplier_payments**: FK `supplier_payments_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **ui_events**: FK `ui_events_user_id_fkey` on column(s) user_id referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `user_id` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **user_active_shop**: FK `user_active_shop_user_id_fkey` on column(s) user_id referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `user_id` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **user_permissions**: FK `user_permissions_user_id_fkey` on column(s) user_id referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `user_id` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **user_shop_roles**: FK `user_shop_roles_user_id_fkey` on column(s) user_id referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `user_id` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **warranty_claims**: FK `warranty_claims_created_by_fkey` on column(s) created_by referenced Supabase's internal `auth.users` table (not a `public` schema table) — in Laravel this must reference the `users` table instead. Verify column `created_by` becomes `users.id` (unsignedBigInteger or uuid depending on chosen user-id strategy).
- **customers**: Partial/expression index `customers_one_system_per_shop` (UNIQUE btree (shop_id) WHERE is_system = true) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **customers**: Partial/expression index `customers_shop_phone_active_idx` (UNIQUE btree (shop_id, phone) WHERE status = 'active') cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **inventory_batches**: Partial/expression index `idx_inventory_batches_product_expiry` (btree (product_id, expiry_date) WHERE expiry_date IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **inventory_drift_alerts**: Partial/expression index `ux_drift_open_per_product` (UNIQUE btree (shop_id, product_id) WHERE resolved_at IS NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **inventory_ledger**: Partial/expression index `idx_inv_ledger_batch` (btree (batch_id) WHERE batch_id IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **product_variants**: Partial/expression index `uq_pv_active` (UNIQUE btree (product_id, COALESCE(ram,''), COALESCE(storage,''), COALESCE(color,'')) WHERE status='active') cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **products**: Partial/expression index `products_shop_barcode_uk` (UNIQUE btree (shop_id, barcode) WHERE barcode <> '') cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **products**: Partial/expression index `products_shop_sku_uk` (UNIQUE btree (shop_id, sku) WHERE sku <> '') cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **products**: Partial/expression index `uq_products_shop_barcode` (UNIQUE btree (shop_id, barcode) WHERE barcode IS NOT NULL AND barcode <> '') cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **products**: Partial/expression index `uq_products_shop_sku` (UNIQUE btree (shop_id, sku) WHERE sku IS NOT NULL AND sku <> '') cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **purchase_returns**: Partial/expression index `idx_purchase_returns_number` (UNIQUE btree (return_number) WHERE deleted_at IS NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **purchase_returns**: Partial/expression index `uq_purchase_returns_idem` (UNIQUE btree (shop_id, idempotency_key) WHERE idempotency_key IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **purchases**: Partial/expression index `uq_purchases_shop_idempotency` (UNIQUE btree (shop_id, idempotency_key) WHERE idempotency_key IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **returns**: Partial/expression index `ux_returns_shop_business_return_no` (UNIQUE btree (shop_id, business_return_no) WHERE business_return_no IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **sales**: Partial/expression index `sales_shop_invoice_uk` (UNIQUE btree (shop_id, invoice_no) WHERE invoice_no <> '') cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **stock_items**: Partial/expression index `idx_stock_imei` (btree (imei1) WHERE imei1 IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **stock_items**: Partial/expression index `idx_stock_items_barcode` (btree (barcode) WHERE barcode IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **stock_items**: Partial/expression index `idx_stock_items_imei2` (btree (imei2) WHERE imei2 IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **stock_items**: Partial/expression index `idx_stock_items_sale` (btree (sale_id) WHERE sale_id IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **stock_items**: Partial/expression index `idx_stock_items_serial` (btree (serial_number) WHERE serial_number IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **stock_items**: Partial/expression index `idx_stock_items_variant` (btree (variant_id) WHERE variant_id IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **stock_items**: Partial/expression index `stock_items_label_printed_at_idx` (btree (purchase_id) WHERE label_printed_at IS NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **suppliers**: Partial/expression index `suppliers_shop_phone_active_idx` (UNIQUE btree (shop_id, phone) WHERE status = 'active') cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **transactions**: Partial/expression index `idx_transactions_reference` (btree (reference_id) WHERE reference_id IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **transactions**: Partial/expression index `idx_transactions_status` (btree (status) WHERE status <> 'active') cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **transactions**: Partial/expression index `ux_transactions_reversal_of` (UNIQUE btree (reversal_of) WHERE reversal_of IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **units_of_measure**: Partial/expression index `uq_uom_builtin_code` (UNIQUE btree (code) WHERE is_builtin = true AND shop_id IS NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **units_of_measure**: Partial/expression index `uq_uom_shop_code` (UNIQUE btree (shop_id, code) WHERE shop_id IS NOT NULL) cannot be replicated as a plain MySQL index. Enforce the underlying business rule in the Laravel service layer (inside a DB transaction with a row lock where it guards against a race condition) instead of relying on the database to reject the duplicate. See the matching Phase-3 service for how this is enforced.
- **(general)**: Table `returns` -> model `SalesReturn` and `return_items` -> `SalesReturnItem`: PHP reserves the word `return` as a keyword, so a class literally named `Return` is illegal. Table/column names in the DB are unaffected, only the Eloquent model class names differ from a naive singularization.
- **accounts**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **accounts**: Column `opening_date` default needs manual attention: APP_MUST_SET_BD_DATE
- **accounts_reset_snapshots**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **audit_logs**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **audit_logs**: Column `user_id` default needs manual attention: UNHANDLED_DEFAULT:auth.uid()
- **brands**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **categories**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **customer_groups**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **customers**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **daily_closings**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **products**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **variant_groups**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **product_variants**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **stock_items**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **damaged_items**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **sales**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **sales**: Column `date` default needs manual attention: APP_MUST_SET_BD_DATE
- **dues**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **due_collections**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **due_collections**: Column `date` default needs manual attention: APP_MUST_SET_BD_DATE
- **expenses**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **expenses**: Column `date` default needs manual attention: APP_MUST_SET_BD_DATE
- **export_history**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **export_history**: Column `user_id` default needs manual attention: UNHANDLED_DEFAULT:auth.uid()
- **suppliers**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **purchase_orders**: Column `order_date` default needs manual attention: APP_MUST_SET_BD_DATE
- **goods_receipts**: Column `receive_date` default needs manual attention: APP_MUST_SET_BD_DATE
- **installments**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **installments**: Column `start_date` default needs manual attention: APP_MUST_SET_BD_DATE
- **installment_payments**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **installment_payments**: Column `date` default needs manual attention: APP_MUST_SET_BD_DATE
- **mobile_banking_services**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **mobile_banking_services**: Column `date` default needs manual attention: APP_MUST_SET_BD_DATE
- **opening_stock**: Column `opening_date` default needs manual attention: APP_MUST_SET_BD_DATE
- **personal_ledger_people**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **personal_ledger_transactions**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **personal_ledger_transactions**: Column `date` default needs manual attention: APP_MUST_SET_BD_DATE
- **print_templates**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **product_images**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **purchase_drafts**: Column `date` default needs manual attention: APP_MUST_SET_BD_DATE
- **purchases**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **purchases**: Column `date` default needs manual attention: APP_MUST_SET_BD_DATE
- **purchase_items**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **reconciliations**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **reconciliations**: Column `date` default needs manual attention: APP_MUST_SET_BD_DATE
- **returns**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **sale_items**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **sms_automation_rules**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **sms_logs**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **sms_settings**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **sms_templates**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **stock_movements**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **supplier_payments**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **supplier_payments**: Column `date` default needs manual attention: APP_MUST_SET_BD_DATE
- **transactions**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **transactions**: Column `date` default needs manual attention: APP_MUST_SET_BD_DATE
- **warranty_claims**: Column `shop_id` default needs manual attention: APP_MUST_SET_SHOP_ID
- **warranty_claims**: Column `claim_date` default needs manual attention: APP_MUST_SET_BD_DATE
- **(general)**: 2 foreign key(s) were self-referential or pointed to a table created later in dependency order; these were added in a separate final migration `2026_12_16_012300_add_deferred_foreign_keys.php` instead of inline at table-creation time.
- **sales_financial_ledger**: No explicit model-name mapping found; skipped model generation — add manually.
- **v_batch_expiry_status**: No explicit model-name mapping found; skipped model generation — add manually.
- **v_inventory_current_stock**: No explicit model-name mapping found; skipped model generation — add manually.

## Model class naming exceptions

- `returns` table -> `SalesReturn` model, `return_items` -> `SalesReturnItem` (PHP reserves `return` as a keyword; a class literally named `Return` is illegal).

## Phase 2: auth, shop isolation, roles/permissions (16 Dec 2026)

Ported from the live Supabase project (functions pulled via `pg_get_functiondef`,
policies via `pg_policies`, 239 policies total at time of writing):

- `current_shop_id()`, `is_super_admin()`, `has_role()`, `has_shop_role()`,
  `is_shop_member()`, `has_permission()` -> `App\Services\Authz` (exact
  logic, same table reads, same membership/super-admin fallback rules).
- `set_active_shop(_shop uuid)` RPC -> `Authz::setActiveShop()`, called from
  `POST /api/auth/active-shop`.
- `handle_new_user()` trigger -> `AuthController::register()`: creates the
  `profiles` row and makes the very first registered user `super_admin`,
  exactly like the original trigger's bootstrap behavior.
- Supabase Auth (GoTrue + JWT) -> Laravel's own `users` table (uuid PK,
  so every existing `created_by`/`user_id` FK across the schema could point
  at it unchanged) + Sanctum personal access tokens for both the web SPA
  and the Android app. Sanctum's `personal_access_tokens` migration was
  changed from `morphs()` to `uuidMorphs()` to match.
- The universal, table-independent half of RLS -- "a row belongs to
  `shop_id = current_shop_id()`, readable by its shop's members or any
  super admin" -- is now `App\Models\Scopes\ShopScope` (an Eloquent global
  scope) + `App\Models\Concerns\BelongsToShop` (auto-fills `shop_id` on
  create). Applied to all 65 models whose table has a `shop_id` column.
  This also naturally resolves every column the Phase 1 generator flagged
  as `APP_MUST_SET_SHOP_ID` (no Postgres default could be mapped because
  the default was `current_shop_id()`) -- the app now sets it the same way,
  at create time, from the authenticated user's active shop.
- **Not** ported to the blanket scope: `user_active_shop`, `user_shop_roles`,
  `user_permissions`. These three tables are the authorization system
  itself and their real access rules are not "current shop only" (e.g. a
  user can read their own `user_shop_roles` rows across every shop they
  belong to, not just the active one) -- see the comment in each model.
- **Deferred to Phase 3**, by design: the per-action, per-role write gates
  that sat on top of the blanket shop scope in the original 239 policies
  (e.g. only `shop_admin`/`manager` may delete a `sale` or an `account`;
  only `shop_admin` may update `user_shop_roles`). These varied table by
  table and action by action, so they belong next to each feature's
  business logic as Laravel Policy classes/Gates built on
  `Authz::hasShopRole()` / `Authz::hasPermission()`, not as a generic rule.
- Verified: `php artisan migrate:fresh` (88 tables, 204 FKs incl. 35 to
  `users`) + a full HTTP round trip (register -> first user becomes
  super_admin -> token issued -> `/me` reflects it -> login/wrong-password/
  logout all behave correctly) + a shop-isolation smoke test confirming a
  non-admin user only sees their own shop's rows while an unauthenticated/
  console context sees everything (service-role-equivalent access).
- Framework upgraded from Laravel 11 to Laravel 12 (`^12.0`) at this point,
  before any business logic was built on it, to clear 35 known CVEs in
  laravel/framework that had no 11.x patched release (`composer audit`
  confirmed clean afterward).

## Phase 3: business logic (17 Dec 2026, in progress)

Porting the ~216 original Postgres RPC functions/triggers one at a time
into Laravel Service classes, each pulled fresh from the live Supabase
project via `pg_get_functiondef` before being ported, then cached (but not
committed as code) under `.schema_raw/functions/*.sql` for traceability.
Every original error message, validation order, and locking strategy is
kept byte-identical; the only differences are the ones the platform
forces (see each service's class doc comment for specifics).

### `complete_pos_sale(_payload jsonb)` -> `App\Services\Sales\CompletePosSaleService`
The POS checkout RPC: validates the cart and payment reconciliation,
creates the `sale` + `sale_items`, resolves COGS per line (extra-line cost,
else the chosen stock unit's cost, else the product's cost, else the most
recent confirmed/received purchase cost), allocates inventory (the exact
unit if given, else FIFO via `ORDER BY created_at ... FOR UPDATE SKIP
LOCKED`), posts payment transactions and account balance changes, and
creates a `due` row if underpaid. Verified via `php artisan tinker`: a
full cash sale (correct stock/profit/balance/due-free result), an
insufficient-stock case (matches the original's "any stock exists at all"
check, not just "enough stock"), and a partial-payment case (correct due
amount and due row).

### `cancel_sale(_sale_id uuid)` -> `App\Services\Sales\CancelSaleService`
Reverses a confirmed sale: gated to `shop_admin`/`super_admin` via the new
`Authz::isAdminOrSuper()` (ported from `is_admin_or_super`); voids the
sale's own payment/change transactions; reverses every due collection made
against the sale's due; restores allocated stock units to `in_stock` (or,
for a sale item with a single non-allocated `stock_item_id`, restores that
unit directly as a fallback, mirroring the original's two code paths);
deletes the stock allocations; marks the sale `cancelled`; writes an
`audit_logs` row. Two new supporting services were built alongside it,
both faithful ports of functions `cancel_sale` depends on:

- `App\Services\Inventory\InventoryService::recordMovement()` ports the
  richer of `inv_record_movement`'s two Postgres overloads (the one that
  writes to both `inventory_ledger` and `inventory_movements`, for
  backward compatibility -- the simpler, ledger-only overload is not
  currently called by anything ported so far and was left un-ported).
  Recomputes `running_balance` from the last ledger row for the
  shop+product, and enforces the same negative-stock guard keyed on
  `products.allow_negative_stock`.
- `App\Services\Finance\DueCollectionReversalService::reverse()` ports
  `_reverse_due_collection_ledger`: if the original `due_collection`
  transaction is still active, voids it in place; otherwise posts a new
  debit `due_collection_reversal` transaction. Idempotency note (kept
  faithful to the original, not "fixed"): the guard that returns
  `already_reversed` only covers the *second* path (a `due_collection_
  reversal` transaction already exists for this collection) -- if the
  first reversal instead voided the original transaction, nothing stops a
  second call on the same collection id from falling through to posting a
  fresh reversal. This is the original Postgres function's own behavior,
  carried over unchanged per the "nothing should change" requirement, not
  a bug introduced here.

Verified via `php artisan tinker` against a real MariaDB instance across 5
scenarios: (A) plain cash sale cancelled -- stock restored, transaction
voided, allocations deleted, audit log written; (B) cancelling an
already-cancelled sale correctly throws "Sale already cancelled"; (C) a
partially-paid sale with a due collection against it -- cancelling
reverses both the sale payment and the due collection, restores stock,
and reports the correct reversed amount; (D) the `reversal_posted` path's
own idempotency guard (a second call against the same collection returns
`already_reversed`); (E) a `cashier`-role user is correctly blocked with
"Only Shop Admin or Super Admin can cancel sales".

Added `Authz::isAdminOrSuper(?string $uid)`, a direct port of
`is_admin_or_super(_uid uuid)`: super admin, or an active `shop_admin` in
the user's current shop.

Next up: `edit_sale_financial` (two overloads), `reverse_due_collection`
(the public wrapper around `_reverse_due_collection_ledger`, used outside
of cancellation), `collect_sale_due`, `collect_customer_bulk_due`, then
purchasing and returns/exchange RPCs.

## Phase 3 continued: account-balance sync fix, then due-collection RPCs (17 Dec 2026)

### Correctness fix: account balances must flow through one place, not be hand-updated per service
While porting the next batch of RPCs, discovered that the original system
keeps `accounts.current_balance` in sync via a single Postgres trigger --
`trg_transactions_balance_sync` (AFTER INSERT/UPDATE/DELETE ON
`transactions`, function `sync_account_balance()`) -- not by each RPC
updating the balance itself. Every original RPC (`complete_pos_sale`
included) only ever inserts/updates rows in `transactions`; the trigger is
what actually adjusts the account balance, including reversing it the
moment a transaction is voided, un-voided, moved to a different account,
or deleted.

`CompletePosSaleService` (committed earlier this session) had instead
called `Account::increment()/decrement()` by hand after each
`Transaction::create()`. That produced the right balance for a normal
sale, but **`CancelSaleService`'s void step never reversed the account
balance at all** -- cancelling a sale correctly voided the transaction row
and restored stock, but left the account's money credited. This was a
real bug in already-pushed code, not a hypothetical one.

Fixed by porting the trigger itself, once, as
`App\Models\Concerns\SyncsAccountBalance` (applied to the `Transaction`
model) -- it mirrors `sync_account_balance()`'s exact impact calculation
(`+amount` for an active credit, `-amount` for an active debit, `0`
otherwise) on `created`, `updating`, and `deleted` events, including the
"account changed" case. Every manual `Account::increment()/decrement()`
call was then removed from `CompletePosSaleService` and
`CollectSaleDueService`; no other service ever had one. Two subtleties
the port had to get right that the original trigger doesn't have to worry
about (Postgres resolves column defaults and NEW/OLD row state before a
trigger ever runs; Eloquent does not):
- `Transaction` now declares `protected $attributes = ['status' =>
  'active']`, so a freshly-created in-memory instance already carries the
  same default the `status` column has at the database level. Without
  this, a `Transaction::create()` call that (correctly, matching the
  original RPCs) never sets `status` explicitly would leave it `null` in
  memory -- making the balance math on that insert a no-op, and worse,
  making a *later* `$tx->update(['status' => 'voided'])` compute its "old
  impact" from a `null` status instead of `'active'`, so the reversal
  would also silently no-op.
- Re-verified `complete_pos_sale` and `cancel_sale` end-to-end afterward
  (see below) specifically asserting account balances, including that
  cancelling a sale now correctly brings the balance back to exactly what
  it was before the sale.

### `collect_sale_due` -> `App\Services\Finance\CollectSaleDueService`
Records a single due payment against one sale; updates `sales`/`dues`,
inserts the `due_collections` row (explicitly setting `date` to
`BdDate::today()`, same `bd_today()`-default gap as elsewhere), and posts
the credit transaction.

### `collect_customer_bulk_due` -> `App\Services\Finance\CollectCustomerBulkDueService`
Applies one payment across a customer's outstanding dues oldest-first,
then any leftover against their carried-over `opening_balance`.

### `reverse_due_collection` -> `App\Services\Finance\ReverseDueCollectionService`
The public, manager-gated (`Authz::isManager()`, port of `is_manager`) way
to undo a single due payment outside of a full sale cancellation. Calls
`DueCollectionReversalService` for the ledger reversal, rolls back the
`due`/`sale` balances, and (unlike `cancel_sale`'s own reversal path)
deletes the `due_collections` row itself.

### `change_due_collection_account` -> `App\Services\Finance\ChangeDueCollectionAccountService`
Moves a due payment from one account to another: reverses it out of the
old account via `DueCollectionReversalService`, posts a fresh credit into
the new one, and updates the `due_collections.account_id`.

### `edit_sale_financial` -> `App\Services\Sales\EditSaleFinancialService`
Both Postgres overloads collapse to one method (`$subtotal` defaults to
null, matching the 8-arg overload forwarding to the 9-arg one). Edits a
confirmed sale's subtotal/discount/customer and, if a new `paid_amount` is
given, voids the old sale/sale_change transactions and posts a new one for
whatever wasn't already covered by due collections.

### Not yet ported
`validate_due_collection_sale`, a Postgres trigger on `due_collections`
that re-validates amount/sale-status/ownership/account on every direct
insert or update to that table. Left un-ported for now because every
current write path to `due_collections` (the two collect-* services and
the one in `cancel_sale`/reversal flows) already performs equivalent or
stricter checks before writing. Flagged here rather than silently skipped;
should become a model `creating`/`updating` hook on `DueCollection` before
any future code writes to that table through a path that doesn't already
validate it.

Verified via `php artisan tinker` against a real MariaDB instance across 7
new scenarios, run after a `migrate:fresh`: partial due collection, an
over-collection rejection, a full reversal (confirms balance and
sale/due state restored exactly), a manager-only gate rejection, an
account-to-account move (confirms both account balances end up correct),
a financial edit that fully settles a sale, and a bulk due payment that
spans two invoices plus the remaining opening balance. Re-ran the full
`complete_pos_sale` and `cancel_sale` suites afterward with no
regressions, this time also asserting account balances explicitly.

## Account balance: the real source of truth, and a false alarm resolved (16 Dec 2026)

While researching `cancel_purchase`/`edit_purchase` for porting, found that
those two functions (and `create_quick_purchase`, `post_return_settlement`,
`complete_pos_sale`) each do **both**: an INSERT/UPDATE/DELETE on
`transactions` (which fires `trg_transactions_balance_sync` ->
`sync_account_balance()`, the trigger ported earlier as
`SyncsAccountBalance`) **and** a direct
`UPDATE accounts SET current_balance = current_balance ± X`. At first this
looked exactly like the bug already found and fixed once in this same
session (`CompletePosSaleService` manually calling `Account::increment()`
on top of a trigger that would also apply it) -- i.e. a live, continuous
double-counting-or-cancellation bug in production, on every sale,
purchase, and purchase cancellation.

It is not a bug. Live (read-only) inspection of `accounts` found a third
trigger layer sitting on the `accounts` table itself that neither earlier
investigation had surfaced:

- `trg_accounts_derive_balance` (BEFORE UPDATE OF `current_balance`,
  `opening_balance` -> `accounts_derive_balance()`): ignores whatever value
  is being written and recomputes `NEW.current_balance :=
  opening_balance + SUM(active transactions)` from the ledger, every
  single time `accounts` is updated, by anything, for any reason. This
  makes `current_balance` fully idempotent: it does not matter how many
  times, or by what delta, something tries to update it -- the stored
  value always ends up exactly the ledger truth.
- `trg_accounts_non_negative_balance` (BEFORE UPDATE OF `current_balance`
  -> `enforce_non_negative_account_balance()`): fires after the recompute
  above, and raises `insufficient_account_balance: account "X" has only
  Y available, needs Z` if the (correct, recomputed) balance would go
  negative and lower than it was -- unless an admin override GUC
  (`app.allow_negative_balance = 'on'`) is set, used only for
  corrections/migrations.
- `trg_accounts_log_balance_change` (AFTER UPDATE OF `current_balance` ->
  `log_account_balance_change()`): writes an `audit_logs` row
  (`action = 'balance_change'`) with before/after/amount/direction
  whenever `current_balance` actually changed.

Confirmed empirically against live production data (read-only: a plain
`SELECT`, no writes) across the top 10 accounts by transaction count
(the busiest, `Cash`, has 4,251 transactions): `accounts.current_balance`
exactly equals `opening_balance + SUM(active transactions)` for every one
of them, to the cent, with zero drift. This proves the recompute trigger
is the system's real, continuously-exercised balance invariant, not a
dormant or unused one -- and that the redundant manual `UPDATE` statements
scattered across `complete_pos_sale`/`create_quick_purchase`/
`cancel_purchase`/`edit_purchase`/`post_return_settlement` are genuinely
harmless: each one triggers the same recompute, which lands on the exact
same correct value regardless of what delta the statement itself
intended. (A direct rollback-wrapped SQL test to watch this mechanically
in real time was attempted and correctly blocked by the project's
strictly-read-only Supabase safeguard; the live-data comparison above is
the evidence this conclusion rests on instead.)

**What this Laravel port does, and why it isn't a literal line-for-line
copy of the trigger stack:** rather than porting three separate trigger
layers, all three responsibilities (recompute, non-negative guard, audit
log) are folded into one trait on the `Account` model,
`App\Models\Concerns\DerivesAccountBalance`:

- `saving`: if the account already exists, always recomputes
  `current_balance` from the ledger (opening_balance + sum of active
  transactions) -- unconditionally, not just when the incoming value
  looks dirty, so it self-heals on every save regardless of cause -- then
  raises the same `insufficient_account_balance: ...` message if that
  recomputed value is negative and lower than before, unless
  `Account::$allowNegativeBalance` is set (via
  `Account::withNegativeBalanceAllowed(fn () => ...)`, the port of the
  Postgres GUC override).
- `saved`: writes the same `audit_logs` `balance_change` row shape
  (`account_name`, `balance_before`, `balance_after`, `amount`,
  `direction`) whenever the balance actually moved.

`App\Models\Concerns\SyncsAccountBalance` (on `Transaction`) no longer
computes an incremental delta itself -- it only needs to know **which**
account(s) a transaction create/update/delete touches, load+lock that
account, and call `$account->touchBalance()` (a thin wrapper around
`save()`); `DerivesAccountBalance` guarantees whatever gets saved is
correct. This was a deliberate simplification over porting the Postgres
trigger history literally (incremental-sync trigger + later-added
recompute-override trigger, both still present because nothing ever
cleaned up the now-redundant incremental one) -- the end state
(`current_balance` always exactly `opening_balance + SUM(active
transactions)`, same negative-balance guard, same audit trail) is
identical; only the internal mechanism is simpler.

**A real bug this process did catch and fix**, found while testing the
above: `SyncsAccountBalance`'s `created`/`deleted` event handlers were
each opening their own `DB::transaction()` to touch the affected account.
If the enclosing service call didn't *also* wrap the whole operation in
its own transaction (every current service does, but nothing enforced
it), a balance-guard rejection would roll back only the account-side
update -- the `Transaction` row's own INSERT/DELETE, which had already
executed as its own auto-committed statement, would be left behind as an
orphan row with no matching balance effect. Fixed by overriding
`save()`/`delete()` on the `Transaction` model (in `SyncsAccountBalance`)
to wrap `parent::save()`/`parent::delete()` in `DB::transaction()`
themselves, so the row's own write and its consequential balance
recompute are one atomic unit by construction, regardless of whether the
caller remembered to wrap anything. Laravel nests transactions as
savepoints, so this is free/transparent when a service's own
`DB::transaction()` is already open (the normal case).

Also added, matching the original 1:1 and previously missing from the
port entirely: `php artisan accounts:reconcile` (optional `--shop=`), a
direct port of `reconcile_all_account_balances()` -- a belt-and-braces
admin/maintenance tool that force-recomputes every account from its
ledger. Not wired into any hot path; exists purely as the same
defense-in-depth utility the original system has.

Tested via `php artisan tinker` against a real MariaDB instance (after
`migrate:fresh`): balance recomputes correctly from the ledger rather
than drifting incrementally; the non-negative guard rejects an
over-debit with the exact original message format *and* leaves no orphan
transaction row behind (the bug above, confirmed fixed); the admin
override allows a deliberate negative balance and resets itself
afterward; and audit-log rows are written with the correct
before/after/amount/direction shape. Re-ran the full `cancel_sale` (11
assertions) and due-collection (7 scenarios) suites afterward with zero
regressions.

**Unblocks**: `cancel_purchase`, `edit_purchase`, and
`post_return_settlement` can now be ported safely, relying solely on
`SyncsAccountBalance`/`DerivesAccountBalance` for every balance change and
omitting their original manual `UPDATE accounts ...` / `update_account_balance(...)`
calls entirely (proven redundant above) -- porting those calls literally
into this Laravel system, which has no recompute-override safety net
*independent of* `DerivesAccountBalance` itself, would reintroduce the
exact double-counting that was ruled out for Postgres only because of its
extra trigger layer.

## Returns / exchanges: dead code found, live path ported (16 Dec 2026)

Before porting anything in the returns area, grepped the live frontend
(`/home/claude/dokan-managment`) for every return/purchase-return RPC
name to separate what's actually called from what's unreferenced
leftover code, to avoid repeating the `void_return_exchange` mistake
(see that function's own note elsewhere in this file) of discovering
dead code only after investing effort porting it.

**`post_return_settlement(_account_id, _amount, _return_id, _description)`
is dead code and was *not* ported.** Confirmed two ways:
- Frontend grep: zero references anywhere in
  `dokan-managment/src` -- not called from any hook, component, or RPC
  invocation.
- Postgres-side: queried `pg_get_functiondef(...)` across every function
  in the database for the literal text `post_return_settlement` -- no
  other function calls it either. It is not a helper invoked internally
  by `process_return_exchange` or anything else; it is simply unused.

Porting it would have meant maintaining a service with no caller and no
test coverage from real usage. Left unported, matching the
`void_return_exchange` precedent of flagging rather than blindly
replicating.

**`process_return_exchange(_payload jsonb)` is live** (confirmed via
`useReturns.ts`) and was ported in full as
`App\Services\Returns\ProcessReturnExchangeService` (+ `ReturnItem` model,
`ReturnsController@processReturnExchange`, `POST /returns/process`).
This is the actual "process a return, optionally with an exchange"
entry point used by the app's Return dialog. Notable preserved quirks,
all deliberate (verified against the live function source, not
"improved" on):

- If a sale has more than one matching `Due` row, **each** gets the
  *full* resolved-due amount subtracted (not split proportionally) --
  this is exactly what the original SQL does (`UPDATE dues SET ... WHERE
  sale_id = ...`, no per-row division), so it's preserved even though it
  looks odd.
- No admin/manager gate on this RPC, unlike `cancel_purchase`/
  `edit_purchase` -- the original only checks `auth.uid() IS NOT NULL`,
  so any authenticated shop member can process a return. Preserved as-is.
- Exchange-item stock lookup **unconditionally overwrites**
  `unit_cost`/`product_id`/`variant_id` from the replacement stock item,
  including overwriting with `null` if the stock item isn't found --
  this reproduces Postgres `SELECT ... INTO`'s real behavior (it clears
  the target variables on no match) rather than falling back to
  whatever the payload supplied, which would have been a plausible but
  incorrect "fix". The resulting error for a missing/wrong-shop
  replacement unit is the same (slightly misleading, but original)
  "Replacement unit does not belong to the active shop" message in both
  cases -- there's no separate "not found" message in the source either.
- No manual `UPDATE accounts` anywhere in this function (the original
  doesn't do one here, unlike `cancel_purchase`/`edit_purchase`) --
  settlement payments are posted as plain `Transaction::create()` rows
  and `DerivesAccountBalance` does the rest, same as everywhere else.

Tested end-to-end against a real MariaDB instance: full refund of a
single-item sale (stock restocked, sale zeroed out, due resolved,
account debited, audit trail written); return + exchange where the
replacement item costs more and the customer pays the difference
(exchange sale created, stock allocation moved, account net effect
verified); and the two up-front validation errors (`no return items`,
`unauthenticated`). All passing, zero regressions in the five earlier
suites (`cancel_sale`, due-collection services, balance-guard,
`cancel_purchase`, `edit_purchase`) after `migrate:fresh`.

## void_return_exchange: pre-existing production defect, ported against real schema (16 Dec 2026)

`void_return_exchange(_return_id uuid, _reason text)` is wired up live in
the frontend (`ReturnDetailsSheet.tsx` -- a "void return" button), so the
intent is real and in active use. But the function as it exists in
Postgres right now has **two independent bugs** that would make every
call to it fail, confirmed by direct inspection rather than assumption:

1. Its step 3 (`UPDATE public.transactions SET is_voided = true, ...
   WHERE related_module = 'return' AND related_id = _return_id`)
   references four columns that do not exist on `transactions` at all:
   `is_voided`, `related_module`, `related_id`, `updated_at`. Confirmed
   via `information_schema.columns` -- the real columns for this purpose
   are `status`/`void_reason`/`voided_by`/`voided_at` and
   `reference_type`/`reference_id`, the same ones every other
   voiding/cancellation RPC in this system actually uses.
2. Its inventory-reversal step passes `txn_type => 'inventory_correction'`
   to `inv_record_movement`, which is not a valid value of the
   `inventory_txn_type` enum in Postgres either (confirmed via
   `pg_enum`) -- the real values are `opening_stock`/`purchase`/
   `purchase_return`/`sale`/`sales_return`/`stock_adjustment`/`damage`/
   `manual_correction`/`transfer_in`/`transfer_out`.
3. (Also calls `public.log_audit(...)`, which does not exist as a
   function at all -- confirmed via `pg_proc`.)

Any one of these three would throw a Postgres error on every real
invocation. This is a genuine pre-existing production defect, unrelated
to this migration -- flagging prominently rather than quietly
replicating it.

**Decision**: ported the function's clear *intent* (reverse a processed
return/exchange: restock-then-flip-to-sold the returned items, reverse
the exchange sale via the existing `cancel_sale` port, void the
settlement transactions, reopen any dues/due_collections the return had
resolved, and soft-delete the return) against the system's actual
current schema, as `App\Services\Returns\VoidReturnExchangeService` (+
`ReturnsController@voidReturnExchange`, `POST /returns/{returnId}/void`):

- Transaction voiding uses the real `status`/`void_reason`/`voided_by`/
  `voided_at` columns and `reference_type='return'` (the same
  `reference_type` `ProcessReturnExchangeService` posts settlement
  payments under), voided one model instance at a time (not a bulk
  query-builder update) so `SyncsAccountBalance` recomputes the
  account's balance automatically -- same established pattern as
  `CancelSaleService`.
- Inventory reversal uses `txn_type='manual_correction'` (the closest
  valid enum value to the original's invalid literal) with
  `quantity_out = item.quantity` (reversing the restock-in that
  `process_return_exchange` posted).
- Audit logging uses the real `AuditLog` model in place of the missing
  `log_audit()`.
- Due/due_collection reversal keys off the exact note text
  `ProcessReturnExchangeService` writes ("Resolved by Return
  {returnId} against Invoice ..."), which is always keyed by the raw
  return UUID in this system right now since `business_return_no` is
  never populated (`trg_returns_generate_number` not yet ported -- same
  known gap noted under `process_return_exchange` above) -- this
  mirrors the original's own `note LIKE 'Resolved by Return '||id||'%'`
  matching strategy exactly, just keyed reliably rather than by a
  column that would currently always be null anyway.
- Preserved one notable original quirk as-is rather than "fixing" it:
  the function restocks/flips every return item back to `sold`
  unconditionally, without re-checking each item's original return
  `condition` (so a `damaged`/`scrap` item is also flipped to `sold` on
  void, same as a `good` one) -- and it does **not** restore the sale's
  `total_amount` (only `due_amount`/`paid_amount`/`status`), exactly
  matching the original SQL's own `UPDATE sales SET ...` column list.

Tested end-to-end against a real MariaDB instance: void a refund return
(stock flipped back to sold, account balance restored by voiding the
refund transaction, due reopened with its remaining_amount restored,
sale status/due_amount/paid_amount restored, return marked
is_deleted/cancelled, audit log written); cashier blocked (manager/
shop_admin/super_admin only, matching the original's permission check);
double-void rejected; voiding an unknown return rejected. All passing,
zero regressions across the full existing suite (`cancel_sale`,
due-collection services, balance-guard, `cancel_purchase`,
`edit_purchase`, `process_return_exchange`) after `migrate:fresh`.

## post_cash_transaction / void_cash_transaction (16 Dec 2026)

Straightforward ports of manual "Cash In"/"Cash Out" entry posting and
voiding. `post_cash_transaction` gates on `has_any_role` (any active
shop member, not just admin/manager -- ported as `Authz::hasAnyRole`,
new helper) and posts either a single transaction, or -- when a
`counter_account_id` is supplied -- a linked pair of transactions
(a transfer between two of the shop's own accounts) sharing one
`reference_id` and a `cash_in_linked`/`cash_out_linked` `reference_type`.
No manual account-balance math anywhere (the original doesn't do any
here either); `DerivesAccountBalance` handles it on each `Transaction`
save, as everywhere else in this port.

`void_cash_transaction` is deliberately narrow: it only accepts
`reference_type IN ('manual', 'cash_in_linked', 'cash_out_linked')` --
i.e. only entries `post_cash_transaction` itself could have created --
and rejects anything else (a sale/purchase/return transaction) with a
message naming the correct module to use instead. For a linked
transfer, voiding either leg voids both (matched by shared
`reference_id`+`reference_type`). The original's own manual
`UPDATE accounts SET current_balance = ...` per leg is omitted as
redundant, same reasoning as everywhere else.

**Confirmed working exactly like the original's own non-negative-balance
trigger would**: voiding an old deposit that later withdrawals have
already spent is correctly rejected with the same
`insufficient_account_balance` message `DerivesAccountBalance` produces
elsewhere -- this isn't a bug, it's the same protection the original's
`trg_accounts_non_negative_balance` trigger provides (it fires on
*every* `current_balance` update, including the one `void_cash_transaction`
itself performs in Postgres). Caught this during test-writing when an
initial test tried to void a deposit after other transactions had
already spent part of it; fixed the *test* (used an isolated account)
rather than the service, since the rejection is correct behavior.

Added `App\Services\Authz::hasAnyRole($uid, $shopId)` (port of
`has_any_role`: super admin OR any active role in the shop) as a new
reusable primitive alongside the existing `isSuperAdmin`/`hasShopRole`/
`isShopMember`.

New: `App\Services\Finance\PostCashTransactionService`,
`App\Services\Finance\VoidCashTransactionService`,
`FinanceController@postCashTransaction`/`voidCashTransaction`,
`POST /cash-transactions`, `POST /cash-transactions/{transaction}/void`.

Tested against a real MariaDB instance: simple cash_in/cash_out, a
linked cash->bank transfer (both legs posted/matched correctly),
validation errors (bad kind, non-positive amount, same account used
twice, cross-shop account), voiding a fresh isolated deposit, voiding
a linked transfer (both legs reversed, both balances restored), the
non-negative-guard rejection above, rejecting a non-cash
`reference_type`, double-void, blank reason, and unknown transaction.
All passing, zero regressions across the full prior suite.

## post_expense / update_expense / void_expense (16 Dec 2026)

Straightforward ports of the expense-tracking trio:

- `post_expense`: any shop member (`has_any_role`) can log an expense;
  inserts the `expenses` row and a matching debit `Transaction`
  (`reference_type='expense'`) in one step.
- `update_expense`: gated to manager-or-`accounts_staff`
  (`Authz::isManager() || Authz::hasRole($uid, 'accounts_staff')`).
  Two paths, both preserved exactly: same account -> the existing
  active expense transaction is updated in place (amount/date/
  description/note); different account -> the old transaction is
  voided with a fixed reason and a brand new transaction is posted on
  the new account. No manual account-balance math in either path --
  `DerivesAccountBalance` recomputes whichever account(s) are touched.
- `void_expense`: manager-only. Voids the expense's transaction(s) and
  then **hard-deletes** the expense row (not soft-deleted) -- confirmed
  this isn't a port mistake, it's exactly what the original's own
  `DELETE FROM public.expenses WHERE id = _expense_id` does.

Both `AuditLog::create()` calls explicitly pass `shop_id` even though
the original's own `INSERT INTO audit_logs(...)` statements omit it --
confirmed via `information_schema.columns` that `audit_logs.shop_id`
has a Postgres column default of `current_shop_id()`, the same kind of
platform-forced default MySQL can't carry (same category as the
`bd_today()` gap documented elsewhere); this is the established,
already-used-everywhere fix, not a new one.

**Caught a second instance of the same test-fixture gap found during
the return+exchange work**: an initial version of the test created
accounts with `current_balance => 1000` but no matching
`opening_balance` or ledger entry. The very first expense transaction
against such an account recomputes its balance from
`opening_balance(0) + sum(active transactions)`, discarding the
directly-set `current_balance` entirely and (correctly) raising
`insufficient_account_balance` once a debit pushed the ledger-derived
value negative. Not a service bug -- `DerivesAccountBalance` is
ledger-only by design, matching `accounts_derive_balance()` in
Postgres exactly. Fixed by giving the test accounts their 1000 via
`opening_balance` instead, which the recompute formula actually reads.

New: `App\Services\Finance\PostExpenseService`,
`UpdateExpenseService`, `VoidExpenseService`,
`FinanceController@postExpense`/`updateExpense`/`voidExpense`,
`POST /expenses`, `POST /expenses/{expense}`,
`POST /expenses/{expense}/void`.

Tested against a real MariaDB instance: posting, the manager/
accounts_staff gate on update, same-account amount edit (old
transaction updated in place), cross-account edit (old transaction
voided + new one posted, both balances correct), the manager-only gate
on void, voiding (balance restored, transaction voided, expense row
hard-deleted, audit logs for both update and void), and the two
not-found/validation errors. All passing, zero regressions across the
full prior suite.

## inv_adjust_stock / inv_set_opening_stock / mark_item_damaged / scrap_damaged_item (16 Dec 2026)

**Discovered and fixed a real gap before it shipped, not during testing
this time but during code review of the port itself**: Postgres
actually has **two overloads** of `inv_record_movement` (confirmed via
`pg_get_functiondef`, both overloads pulled together):

- The richer 11-ending-in-4-extra-params overload (`..., _notes,
  _stock_item_id, _variant_id, _batch_id, _serial_id`) ALSO inserts into
  `inventory_movements` for backward compatibility -- and that table's
  `reference_id` column is **NOT NULL** (confirmed via
  `information_schema.columns`). This is the overload sale/purchase/
  return code calls, always with a real reference_id, and the one
  `InventoryService::recordMovement` already ported in an earlier
  segment.
- The simpler 11-positional-arg overload (`..., _reference_type,
  _reference_id, _batch_id, _serial_id, _notes`) only inserts into
  `inventory_ledger` (whose `reference_id` **is** nullable) and never
  touches `inventory_movements` at all. **This is the overload
  `inv_adjust_stock` and `inv_set_opening_stock` actually call**, always
  with `_reference_id = NULL`.

Conflating the two by just making `recordMovement()`'s `referenceId`
parameter nullable (the first instinct) would have silently violated
`inventory_movements.reference_id`'s NOT NULL constraint the moment a
caller of the simpler overload passed null through. Caught this by
re-reading `recordMovement()`'s own internals before reusing it, not by
a failing test. Fixed by adding a second, genuinely separate method --
`InventoryService::recordLedgerMovement()` -- that mirrors the simpler
overload exactly (ledger-only, no `inventory_movements` write, a truly
nullable `reference_id`), and refactoring the shared ledger-row-insert
logic (product lock, balance/negative-stock guard, ledger insert) into
one private `insertLedgerRow()` both public methods call, so there's
one guard implementation, not two copies that could drift.

- `inv_adjust_stock`: gated to shop_admin/manager/inventory_staff/super_admin.
  `direction` ('increase'/'decrease') picks quantity_in vs quantity_out;
  `reason='damage'` maps to ledger `txn_type='damage'`, everything else
  (`loss`/`found`/`correction`/`other` -- the real
  `inventory_adjustment_reason` enum values, confirmed via the
  migration) maps to `'stock_adjustment'`. Posts via
  `recordLedgerMovement()` and an `inventory_adjustments` audit row.
- `inv_set_opening_stock`: **only the simpler 6-param overload was
  ported** -- confirmed via frontend grep (`useInventory.ts`) that the
  UI only ever calls the 6-param version; the richer 9-param overload
  (batch_number/manufacturing_date/expiry_date, confirmed to exist in
  Postgres via the same `pg_get_functiondef` query) is unused from the
  UI and was left unported, same "don't port dead/unreferenced code"
  policy as `post_return_settlement`. Rejects a second call for the
  same shop+product (`opening stock already set`).
- `mark_item_damaged`: deliberately **no role gate at all** beyond
  `auth.uid() IS NOT NULL` -- preserved exactly, not widened or
  narrowed. Blocks marking a `sold` item damaged with a message
  pointing to the Returns flow instead, and blocks anything not
  currently `in_stock`.
- `scrap_damaged_item`: manager/shop_admin/super_admin only
  (`is_manager_in_shop()` -> the already-ported `Authz::isManager()`).
  Flips the damaged_items row to `scrapped` (with `scrapped_date` and
  an optional overridden `scrap_value`) and the stock_items row to
  `scrapped` too, but only if it's still `damaged` (matching the
  original's own `AND status = 'damaged'` guard on that UPDATE).

New: `App\Services\Inventory\InvAdjustStockService`,
`InvSetOpeningStockService`, `MarkItemDamagedService`,
`ScrapDamagedItemService`, `InventoryController` (new controller),
`POST /inventory/adjust`, `/inventory/opening-stock`,
`/inventory/mark-damaged`, `/inventory/scrap-damaged`.

Tested against a real MariaDB instance: opening stock set once then
rejected on a second attempt (and confirmed no `inventory_movements`
row is written, only `inventory_ledger`); the shop-role gate on
adjust-stock; increase/decrease adjustments with both reason-to-txn_type
mappings and correct running-balance math; the no-gate-at-all behavior
of mark-damaged (a cashier can call it) plus its sold/already-damaged/
blank-reason rejections; the manager-only gate and cross-shop checks on
scrap; and the conditional stock-item flip. All passing, zero
regressions across the full prior suite (ten test files now).

## create_ / edit_ / void_personal_ledger_transaction (16 Dec 2026)

Ported the "Amanat/Hawlat" personal ledger feature -- informal deposits,
withdrawals, loans given/received, and balance adjustments tracked
against a person (`personal_ledger_people`) who is not a customer or
supplier, each one also posting a real account transaction.

Key point carried over exactly: `personal_ledger_people.current_balance`
is **not** ledger-derived the way `accounts.current_balance` is -- there
is no Postgres trigger recomputing it from a transaction history, just a
plain `UPDATE ... SET current_balance = current_balance + delta`, so
this port updates it the same direct, incremental way rather than
inventing a recompute mechanism that doesn't exist in the source system.
The *account* side of each entry, by contrast, goes through the normal
`Transaction` save -> `SyncsAccountBalance` -> `DerivesAccountBalance`
path; the original's own final manual `UPDATE accounts SET
current_balance = ...` is omitted as redundant, same as every other RPC
in this port that has one.

- `create_personal_ledger_transaction`: any shop member (`has_any_role`).
  `deposit`/`hawlat_received` credit the person and the account;
  `withdraw`/`expense`/`hawlat_given` debit both; `adjustment` credits
  unless `notes` contains "debit" or "decrease" (case-insensitive),
  exactly matching the original's `ILIKE '%debit%' OR ILIKE '%decrease%'`
  check -- a slightly odd design (reading the posting direction out of
  free-text notes) but preserved as-is, not "improved". `expense`/
  `adjustment` require a non-empty `purpose`. Posts the account
  transaction first with `reference_id = NULL`, then patches it to point
  at the newly-created ledger transaction's id -- mirroring the
  original's own two-step `INSERT ... RETURNING` then `UPDATE
  transactions SET reference_id = ...` exactly (it can't know the ledger
  row's id until after inserting it either).
- `void_personal_ledger_transaction`: Shop Admin / Super Admin only.
  Reverses the person's balance and posts a **new** reversing
  transaction (`reference_type='personal_ledger_void'`) -- it does
  **not** flip the original account transaction to voided at all, unlike
  almost every other void-style RPC in this system. Confirmed this is
  the original's actual behavior, not an omission: it only ever
  `INSERT`s a reversing leg. For the `adjustment` case, the reversal
  direction is determined by checking whether the *linked* account
  transaction was posted as a credit (same ambiguity-resolution
  approach as creation, just inspecting the stored transaction instead
  of free-text notes).
- `edit_personal_ledger_transaction`: literally "void the old one, then
  create a new one carrying forward whatever fields weren't
  overridden" -- not a true in-place edit, matching the original's own
  `PERFORM void(...)` then `RETURN create(...)` body exactly. It has
  **no permission check of its own**; it inherits void's admin-or-super
  gate transitively (confirmed by testing: a cashier's edit call fails
  with void's own error message, not a separate edit-specific one).

New: `App\Services\PersonalLedger\CreatePersonalLedgerTransactionService`,
`EditPersonalLedgerTransactionService`, `VoidPersonalLedgerTransactionService`,
`PersonalLedgerController` (new controller),
`POST /personal-ledger/transactions`,
`/personal-ledger/transactions/{transaction}/edit`,
`/personal-ledger/transactions/{transaction}/void`.

Tested against a real MariaDB instance: deposit/hawlat_given/both
adjustment-direction branches with correct person+account balance math;
every validation error; the admin-or-super gate on void (and its
cross-shop check); a full void with correct reversal math, confirming
the original account transaction is left active (not voided); double-void
rejection; edit's void-then-recreate behavior (new ledger transaction
id, old one marked voided with reason "Edited / replaced", new one
carrying the updated amount); edit's gate inherited from void (cashier
blocked with void's own message); and editing an already-voided
transaction rejected. All passing, zero regressions across the full
prior suite (eleven test files now).

## change_sale_payment_account (16 Dec 2026)

Ported the last remaining item from the coordinator's explicit Phase 3
list (`collect_customer_bulk_due`, `change_due_collection_account`, and
this one). Moves a sale/sale_change payment leg from one account to
another -- Shop Admin / Manager only, confirmed via `pg_get_functiondef`.

- Voids the old transaction (`status='voided'`, `void_reason='Moved to
  {account}: {reason}'`), posts a fresh active one in the new account,
  and reuses the existing `SyncsAccountBalance`/`DerivesAccountBalance`
  trait stack to keep both account balances correct automatically --
  no manual balance math, same as every other service in this port.
- **Mixed-payment merge quirk, preserved exactly**: if the destination
  account already holds an active transaction for the same
  reference_type/reference_id/type (the sale already has a leg sitting
  in that account), the two legs are merged into a single combined-amount
  entry rather than left as two separate active transactions on the same
  account -- matches the original's own comment that "the ledger allows
  only one active sale credit per account". Tested with a two-account
  mixed payment (900 cash / 600 mobile) moved so the cash leg lands in
  the mobile account: confirmed both old legs voided, exactly one active
  leg remains for the sale, and its amount is the combined 1500.
- Only `sale`/`sale_change` reference types may be moved here (a
  non-sale transaction, e.g. an expense payment, is rejected with the
  original's own message naming the actual reference_type it got).
- **`sales.payment_account_id` is only conditionally updated** -- and
  only when it already equals the transaction's old account_id. This
  column is never set by sale creation in the live system (confirmed via
  `pg_proc` source search: only `edit_sale_financial`, `edit_purchase`,
  and the quick-purchase RPCs ever write it) -- so in practice this
  branch only matters once a sale has already gone through
  `edit_sale_financial` (not yet ported). The test simulates that prior
  state directly on the `sales` row rather than assuming
  `complete_pos_sale` sets it, since it doesn't.
- A cancelled sale's payments can't be moved (`'This invoice is
  cancelled...'`), moving to the same account is rejected, moving to an
  inactive account is rejected, and a non-manager is rejected with the
  function's own message.

New: `App\Services\Finance\ChangeSalePaymentAccountService`,
`FinanceController::changeSalePaymentAccount`,
`POST /sale-transactions/{transaction}/change-account`.

Tested against a real MariaDB instance: single-leg move with correct
balance reversal/credit, sale's `payment_account_id` sync, audit log
shape; voided/same-account/inactive-account/non-sale/non-manager/
cancelled-sale rejections; and the two-leg merge scenario above. All
passing, zero regressions across the full prior suite (now twelve test
files).

This closes out every item on the coordinator's explicit Phase 3 list:
`process_return_exchange`/`void_return_exchange`,
`post_cash_transaction`/`void_cash_transaction`,
`post_expense`/`void_expense`/`update_expense`,
`inv_adjust_stock`/`inv_set_opening_stock`/`mark_item_damaged`/
`scrap_damaged_item`, `create_`/`edit_`/`void_personal_ledger_transaction`,
`collect_customer_bulk_due`, `change_due_collection_account`/
`change_sale_payment_account` -- all ported, tested, and committed.

## Phase 4: Reports/dashboard API endpoints

Read-only reporting layer, ported from the frontend's direct Supabase
reads (`useDashboardOverview.ts`, `ProfitSummaryReport.tsx`) and RPCs
(`get_erp_cash_overview`, `get_erp_sales_report`,
`get_sale_items_with_cogs`, `get_account_daily_summary`,
`get_account_opening_balance`). Priority order given by the
coordinator, all five implemented this phase:

1. **Dashboard overview** -- `App\Services\Reports\DashboardOverviewService`,
   five methods mirroring the frontend's five separately-queried hooks
   (`salesOverview`, `accountsOverview`, `customerDueOverview`,
   `amanatHawlatOverview`, `recentPurchases`) rather than one combined
   call, so Phase 6 rewiring maps 1:1 onto the existing React Query hooks.
   `salesOverview`'s week boundary is BD-week (Sunday start), matching
   `startOfWeekBD()` in the original frontend util.
2. **Sales summary report** -- `SalesSummaryReportService`, port of
   `get_erp_sales_report`. The original built its filter/sort clause by
   string concatenation (safe there only because every value went through
   `format(%L)`/`USING` binding); this port uses Eloquent's query builder
   instead, which is both simpler and inherently injection-safe, so no
   equivalent string-building was carried over. Unknown `sort_by`/`sort_dir`
   silently falls back to `date desc`, matching the original's forgiving
   behavior rather than erroring.
3. **Profit summary report** -- `ProfitSummaryReportService`. The React
   page (`ProfitSummaryReport.tsx`) does its own client-side aggregation
   in `src/lib/profitAggregation.ts`; it only needs two raw data sources
   (plain `sales` rows, and `get_sale_items_with_cogs` rows), so only
   those two raw endpoints are ported -- the aggregation math itself stays
   in the frontend and does not need a Phase 6 change beyond pointing it
   at the new endpoints. `cost_status`/`unit_cost`/`profit_amount` are
   read as already-populated columns (set by `CompletePosSaleService` at
   sale time), not recomputed -- matches the original RPC, which is a
   join, not a recalculation.
4. **Account statement** -- `AccountStatementService`, port of
   `get_account_daily_summary` + `get_account_opening_balance`. Preserves
   the original's "snapshot-preferring" opening-balance strategy exactly:
   prefers the most recent `daily_closings.closing_balance` strictly
   before the target date when one exists, falls back to
   `account.opening_balance` + a full ledger replay otherwise. Preserves
   the original's 1100-day range cap as a hard `RuntimeException` (422)
   rather than silently truncating the range, since a silently-shortened
   statement that looks complete is more dangerous than a clear error.
5. **Due aging report** -- `DueAgingReportService`, the full-listing
   counterpart to `customerDueOverview`'s top-5 dashboard widget. Same
   eligibility rule throughout the app: `status in (pending, partial)`,
   `remaining_amount > 0`, sale not cancelled. Cancelled-sale dues never
   need an extra filter here because `cancel_sale`'s port (Phase 3)
   already auto-resolves and zeroes them out at cancellation time.

New files: `app/Services/Reports/{DashboardOverviewService,
SalesSummaryReportService, ProfitSummaryReportService,
AccountStatementService, DueAgingReportService}.php`,
`app/Http/Controllers/Api/ReportsController.php`, 13 new `GET` routes
under `/reports/*` in `routes/api.php`. Also added
`Account::transactions()` (a `hasMany` to `Transaction`) -- the model
had no such relation yet; every prior phase queried `Transaction`
directly by `account_id` instead, but the dashboard's per-account
today-in/today-out/variance calculation reads more clearly through
the relation, so it was added as a small, purely-additive model change.

Tested against a real MySQL instance (not sqlite): fresh
`migrate:fresh` (all 85 migrations clean), then a seed script covering
two sales (one cash, one due) with sale items carrying COGS/profit
columns, two accounts with a real credit/debit transaction each, a
customer due, two personal-ledger people (one positive/"amanat", one
negative/"hawlat" balance), a purchase, and a prior day's
`daily_closings` snapshot. All thirteen service methods were called
directly (not just route-matched) and produced correct, hand-verified
numbers, including the account-balance auto-sync trait (`today_in`
credit correctly flowed into `accounts.current_balance` via the
existing `SyncsAccountBalance` trait with zero variance detected) and
the opening-balance snapshot-preferring fallback (cash account's
opening-for-today correctly came from the seeded `daily_closings`
row's `closing_balance` rather than a full ledger replay).

**Explicitly left undone / lower priority** (per the coordinator's
instruction that these may wait for a later pass): Stock Valuation,
Daily Closing Report (list view -- the `daily_closings` table itself is
already fully modeled and migrated, just has no report endpoint yet),
Expense Report, Cash Flow Report, Transactions Report, Account-Wise
Report, Account Reconciliation Report, Customers Report, Customer
Ledger, Supplier Ledger, Supplier Items Report, Installment Overdue
Report, Dead Stock Report, Brand Stock Report, IMEI Report, Warranty
Report, Damage Report, Staff Performance Report, Stock Reconciliation
Report, Purchase Summary Report. None of these block Phase 5/6/7/8;
they are additional read-only endpoints that can be added incrementally
without touching anything built so far.

**Product/business decision, not technical**: none identified this
phase -- all five priority reports map cleanly onto existing ported
business logic and schema with no ambiguous judgment calls beyond the
ones already documented above (which were resolved by matching the
original Postgres function's behavior as closely as MySQL/Eloquent
allows).
