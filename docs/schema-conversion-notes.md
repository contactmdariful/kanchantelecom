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
