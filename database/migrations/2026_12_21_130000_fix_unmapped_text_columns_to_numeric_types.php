<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fixes a systemic Postgres-to-MySQL schema conversion bug: 103 columns
 * across 39 tables were originally generated as `$table->text(...)`
 * with an "UNMAPPED pg type: numeric|integer|bigint" comment in the
 * CREATE TABLE migrations - meaning the conversion tool failed to map these
 * Postgres numeric/integer columns to a MySQL numeric type and silently fell
 * back to TEXT. Found while auditing a user-reported bug where Personal
 * Ledger "Person Detail" showed garbled concatenated numbers
 * ("\u09f30100000.0050.001") instead of a summed total - caused by a sibling
 * issue (Eloquent's decimal:2 cast serializing to JSON as a string; fixed
 * separately via App\Models\Concerns\SerializesDecimalsAsNumbers). These
 * UNMAPPED/text columns have the same symptom with no cast misconfiguration
 * to blame - the DB column itself is plain TEXT, so every value comes back
 * from PDO as a PHP string with nothing to signal otherwise, AND any SQL-level
 * ORDER BY/comparison on these columns is lexicographic, not numeric
 * ("10" sorts before "9").
 *
 * Before writing this migration: confirmed via a direct, read-only audit
 * against the live production database that every one of these columns holds
 * only valid numeric strings (no empty strings, no non-numeric values) - see
 * deploy/probe-validate-unmapped-columns.php (run via the one-off
 * ops-validate-unmapped diagnostic workflow, output clean) - and pulled the
 * exact current nullable/default from information_schema.COLUMNS (see
 * deploy/probe-column-ground-truth.php) so every MODIFY COLUMN below
 * preserves the column's existing nullability and default exactly, changing
 * only its type. Table sizes checked beforehand (deploy/probe-row-counts.php):
 * all well under 10k rows, so each ALTER completes in a moment with no
 * meaningful lock-duration risk.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE `accounts_reset_snapshots` MODIFY COLUMN `manual_count` INT NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `accounts_reset_snapshots` MODIFY COLUMN `recon_count` INT NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `categories` MODIFY COLUMN `display_order` INT NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `customers` MODIFY COLUMN `credit_limit` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `customers` MODIFY COLUMN `opening_balance` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `warranty_duration_months` INT NULL DEFAULT NULL;");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `low_stock_limit` INT NOT NULL DEFAULT 5;");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `reorder_level` INT NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `warranty_duration` INT NULL DEFAULT NULL;");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `expiry_alert_days` INT NOT NULL DEFAULT 30;");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `supplier_return_window_days` INT NULL DEFAULT NULL;");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `item_code` BIGINT NOT NULL;");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `low_stock_threshold` INT NULL DEFAULT NULL;");
        DB::statement("ALTER TABLE `sales` MODIFY COLUMN `customer_paid` DECIMAL(15,2) NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `sales` MODIFY COLUMN `change_amount` DECIMAL(15,2) NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `export_history` MODIFY COLUMN `row_count` INT NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `suppliers` MODIFY COLUMN `payment_terms_days` INT NULL DEFAULT NULL;");
        DB::statement("ALTER TABLE `suppliers` MODIFY COLUMN `opening_balance` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_orders` MODIFY COLUMN `subtotal` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_orders` MODIFY COLUMN `discount_total` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_orders` MODIFY COLUMN `tax_total` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_orders` MODIFY COLUMN `grand_total` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `goods_receipts` MODIFY COLUMN `subtotal` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `goods_receipts` MODIFY COLUMN `landed_cost_total` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `goods_receipts` MODIFY COLUMN `grand_total` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `inventory_batches` MODIFY COLUMN `unit_cost` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `inventory_batches` MODIFY COLUMN `quantity_received` DECIMAL(14,3) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `inventory_ledger` MODIFY COLUMN `quantity_in` DECIMAL(14,3) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `inventory_ledger` MODIFY COLUMN `quantity_out` DECIMAL(14,3) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `inventory_ledger` MODIFY COLUMN `running_balance` DECIMAL(14,3) NOT NULL;");
        DB::statement("ALTER TABLE `inventory_ledger` MODIFY COLUMN `unit_cost` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `inventory_ledger` MODIFY COLUMN `total_cost` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_order_items` MODIFY COLUMN `quantity` DECIMAL(14,3) NOT NULL;");
        DB::statement("ALTER TABLE `purchase_order_items` MODIFY COLUMN `unit_cost` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_order_items` MODIFY COLUMN `discount` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_order_items` MODIFY COLUMN `tax` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_order_items` MODIFY COLUMN `line_total` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_order_items` MODIFY COLUMN `quantity_received` DECIMAL(14,3) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `goods_receipt_items` MODIFY COLUMN `quantity_received` DECIMAL(14,3) NOT NULL;");
        DB::statement("ALTER TABLE `goods_receipt_items` MODIFY COLUMN `unit_cost` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `goods_receipt_items` MODIFY COLUMN `effective_unit_cost` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `inventory_serials` MODIFY COLUMN `unit_cost` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `installments` MODIFY COLUMN `installment_count` INT NOT NULL DEFAULT 1;");
        DB::statement("ALTER TABLE `inventory_adjustments` MODIFY COLUMN `quantity` DECIMAL(14,3) NOT NULL;");
        DB::statement("ALTER TABLE `inventory_adjustments` MODIFY COLUMN `unit_cost` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `received_qty` BIGINT NOT NULL;");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `sold_qty` BIGINT NOT NULL;");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `damaged_qty` BIGINT NOT NULL;");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `returned_qty` BIGINT NOT NULL;");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `expected_on_hand` BIGINT NOT NULL;");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `actual_on_hand` BIGINT NOT NULL;");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `delta` BIGINT NOT NULL;");
        DB::statement("ALTER TABLE `inventory_movements` MODIFY COLUMN `quantity` INT NOT NULL;");
        DB::statement("ALTER TABLE `landed_costs` MODIFY COLUMN `amount` DECIMAL(16,2) NOT NULL;");
        DB::statement("ALTER TABLE `opening_stock` MODIFY COLUMN `opening_quantity` DECIMAL(14,3) NOT NULL;");
        DB::statement("ALTER TABLE `opening_stock` MODIFY COLUMN `opening_unit_cost` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `product_code_counters` MODIFY COLUMN `next_value` BIGINT NOT NULL DEFAULT 1;");
        DB::statement("ALTER TABLE `product_images` MODIFY COLUMN `display_order` INT NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `pur_number_counters` MODIFY COLUMN `next_seq` BIGINT NOT NULL DEFAULT 1;");
        DB::statement("ALTER TABLE `purchase_drafts` MODIFY COLUMN `item_count` INT NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchases` MODIFY COLUMN `other_charges` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchases` MODIFY COLUMN `overall_discount` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_items` MODIFY COLUMN `quantity` INT NOT NULL DEFAULT 1;");
        DB::statement("ALTER TABLE `purchase_items` MODIFY COLUMN `discount` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_items` MODIFY COLUMN `tax` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_items` MODIFY COLUMN `subtotal` DECIMAL(16,2) NULL DEFAULT NULL;");
        DB::statement("ALTER TABLE `purchase_returns` MODIFY COLUMN `total_amount` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_returns` MODIFY COLUMN `return_value` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_returns` MODIFY COLUMN `replacement_value` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_returns` MODIFY COLUMN `net_adjustment` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_returns` MODIFY COLUMN `credit_applied` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_returns` MODIFY COLUMN `cash_refund_amount` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_return_items` MODIFY COLUMN `quantity` DECIMAL(14,3) NOT NULL;");
        DB::statement("ALTER TABLE `purchase_return_items` MODIFY COLUMN `unit_cost` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `purchase_return_replacements` MODIFY COLUMN `quantity` DECIMAL(14,3) NOT NULL;");
        DB::statement("ALTER TABLE `purchase_return_replacements` MODIFY COLUMN `unit_cost` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `quantity` INT NOT NULL DEFAULT 1;");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `extra_line_cost` DECIMAL(14,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `unit_cost` DECIMAL(12,2) NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `total_cost` DECIMAL(12,2) NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `gross_amount` DECIMAL(12,2) NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `discount_amount` DECIMAL(12,2) NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `net_amount` DECIMAL(12,2) NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `profit_amount` DECIMAL(12,2) NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `return_items` MODIFY COLUMN `original_unit_cost` DECIMAL(12,2) NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `return_items` MODIFY COLUMN `original_unit_revenue` DECIMAL(12,2) NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `return_items` MODIFY COLUMN `cogs_reversal` DECIMAL(12,2) NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `return_items` MODIFY COLUMN `revenue_reversal` DECIMAL(12,2) NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `shop_impersonation_sessions` MODIFY COLUMN `duration_seconds` INT NULL DEFAULT NULL;");
        DB::statement("ALTER TABLE `shop_settings` MODIFY COLUMN `default_tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `shop_settings` MODIFY COLUMN `default_discount_value` DECIMAL(12,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `shop_settings` MODIFY COLUMN `rounding_precision` INT NOT NULL DEFAULT 2;");
        DB::statement("ALTER TABLE `shop_settings` MODIFY COLUMN `default_expiry_alert_days` INT NOT NULL DEFAULT 30;");
        DB::statement("ALTER TABLE `shop_settings` MODIFY COLUMN `default_supplier_return_window_days` INT NOT NULL DEFAULT 7;");
        DB::statement("ALTER TABLE `sms_automation_rules` MODIFY COLUMN `trigger_days` INT NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `sms_automation_rules` MODIFY COLUMN `repeat_days` INT NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `stock_movements` MODIFY COLUMN `quantity` INT NOT NULL DEFAULT 1;");
        DB::statement("ALTER TABLE `store_settings` MODIFY COLUMN `low_stock_threshold` INT NOT NULL DEFAULT 1;");
        DB::statement("ALTER TABLE `supplier_purchase_balances` MODIFY COLUMN `purchase_total` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `supplier_purchase_balances` MODIFY COLUMN `paid_amount` DECIMAL(16,2) NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `supplier_purchase_balances` MODIFY COLUMN `outstanding_amount` DECIMAL(16,2) NULL DEFAULT NULL;");
        DB::statement("ALTER TABLE `transactions` MODIFY COLUMN `edit_count` INT NOT NULL DEFAULT 0;");
        DB::statement("ALTER TABLE `welcome_emails` MODIFY COLUMN `sent_count` INT NOT NULL DEFAULT 0;");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE `accounts_reset_snapshots` MODIFY COLUMN `manual_count` TEXT NULL");
        DB::statement("ALTER TABLE `accounts_reset_snapshots` MODIFY COLUMN `recon_count` TEXT NULL");
        DB::statement("ALTER TABLE `categories` MODIFY COLUMN `display_order` TEXT NULL");
        DB::statement("ALTER TABLE `customers` MODIFY COLUMN `credit_limit` TEXT NULL");
        DB::statement("ALTER TABLE `customers` MODIFY COLUMN `opening_balance` TEXT NULL");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `warranty_duration_months` TEXT NULL");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `low_stock_limit` TEXT NULL");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `reorder_level` TEXT NULL");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `warranty_duration` TEXT NULL");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `expiry_alert_days` TEXT NULL");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `supplier_return_window_days` TEXT NULL");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `item_code` TEXT NULL");
        DB::statement("ALTER TABLE `products` MODIFY COLUMN `low_stock_threshold` TEXT NULL");
        DB::statement("ALTER TABLE `sales` MODIFY COLUMN `customer_paid` TEXT NULL");
        DB::statement("ALTER TABLE `sales` MODIFY COLUMN `change_amount` TEXT NULL");
        DB::statement("ALTER TABLE `export_history` MODIFY COLUMN `row_count` TEXT NULL");
        DB::statement("ALTER TABLE `suppliers` MODIFY COLUMN `payment_terms_days` TEXT NULL");
        DB::statement("ALTER TABLE `suppliers` MODIFY COLUMN `opening_balance` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_orders` MODIFY COLUMN `subtotal` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_orders` MODIFY COLUMN `discount_total` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_orders` MODIFY COLUMN `tax_total` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_orders` MODIFY COLUMN `grand_total` TEXT NULL");
        DB::statement("ALTER TABLE `goods_receipts` MODIFY COLUMN `subtotal` TEXT NULL");
        DB::statement("ALTER TABLE `goods_receipts` MODIFY COLUMN `landed_cost_total` TEXT NULL");
        DB::statement("ALTER TABLE `goods_receipts` MODIFY COLUMN `grand_total` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_batches` MODIFY COLUMN `unit_cost` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_batches` MODIFY COLUMN `quantity_received` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_ledger` MODIFY COLUMN `quantity_in` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_ledger` MODIFY COLUMN `quantity_out` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_ledger` MODIFY COLUMN `running_balance` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_ledger` MODIFY COLUMN `unit_cost` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_ledger` MODIFY COLUMN `total_cost` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_order_items` MODIFY COLUMN `quantity` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_order_items` MODIFY COLUMN `unit_cost` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_order_items` MODIFY COLUMN `discount` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_order_items` MODIFY COLUMN `tax` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_order_items` MODIFY COLUMN `line_total` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_order_items` MODIFY COLUMN `quantity_received` TEXT NULL");
        DB::statement("ALTER TABLE `goods_receipt_items` MODIFY COLUMN `quantity_received` TEXT NULL");
        DB::statement("ALTER TABLE `goods_receipt_items` MODIFY COLUMN `unit_cost` TEXT NULL");
        DB::statement("ALTER TABLE `goods_receipt_items` MODIFY COLUMN `effective_unit_cost` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_serials` MODIFY COLUMN `unit_cost` TEXT NULL");
        DB::statement("ALTER TABLE `installments` MODIFY COLUMN `installment_count` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_adjustments` MODIFY COLUMN `quantity` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_adjustments` MODIFY COLUMN `unit_cost` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `received_qty` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `sold_qty` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `damaged_qty` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `returned_qty` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `expected_on_hand` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `actual_on_hand` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_drift_alerts` MODIFY COLUMN `delta` TEXT NULL");
        DB::statement("ALTER TABLE `inventory_movements` MODIFY COLUMN `quantity` TEXT NULL");
        DB::statement("ALTER TABLE `landed_costs` MODIFY COLUMN `amount` TEXT NULL");
        DB::statement("ALTER TABLE `opening_stock` MODIFY COLUMN `opening_quantity` TEXT NULL");
        DB::statement("ALTER TABLE `opening_stock` MODIFY COLUMN `opening_unit_cost` TEXT NULL");
        DB::statement("ALTER TABLE `product_code_counters` MODIFY COLUMN `next_value` TEXT NULL");
        DB::statement("ALTER TABLE `product_images` MODIFY COLUMN `display_order` TEXT NULL");
        DB::statement("ALTER TABLE `pur_number_counters` MODIFY COLUMN `next_seq` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_drafts` MODIFY COLUMN `item_count` TEXT NULL");
        DB::statement("ALTER TABLE `purchases` MODIFY COLUMN `other_charges` TEXT NULL");
        DB::statement("ALTER TABLE `purchases` MODIFY COLUMN `overall_discount` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_items` MODIFY COLUMN `quantity` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_items` MODIFY COLUMN `discount` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_items` MODIFY COLUMN `tax` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_items` MODIFY COLUMN `subtotal` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_returns` MODIFY COLUMN `total_amount` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_returns` MODIFY COLUMN `return_value` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_returns` MODIFY COLUMN `replacement_value` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_returns` MODIFY COLUMN `net_adjustment` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_returns` MODIFY COLUMN `credit_applied` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_returns` MODIFY COLUMN `cash_refund_amount` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_return_items` MODIFY COLUMN `quantity` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_return_items` MODIFY COLUMN `unit_cost` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_return_replacements` MODIFY COLUMN `quantity` TEXT NULL");
        DB::statement("ALTER TABLE `purchase_return_replacements` MODIFY COLUMN `unit_cost` TEXT NULL");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `quantity` TEXT NULL");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `extra_line_cost` TEXT NULL");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `unit_cost` TEXT NULL");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `total_cost` TEXT NULL");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `gross_amount` TEXT NULL");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `discount_amount` TEXT NULL");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `net_amount` TEXT NULL");
        DB::statement("ALTER TABLE `sale_items` MODIFY COLUMN `profit_amount` TEXT NULL");
        DB::statement("ALTER TABLE `return_items` MODIFY COLUMN `original_unit_cost` TEXT NULL");
        DB::statement("ALTER TABLE `return_items` MODIFY COLUMN `original_unit_revenue` TEXT NULL");
        DB::statement("ALTER TABLE `return_items` MODIFY COLUMN `cogs_reversal` TEXT NULL");
        DB::statement("ALTER TABLE `return_items` MODIFY COLUMN `revenue_reversal` TEXT NULL");
        DB::statement("ALTER TABLE `shop_impersonation_sessions` MODIFY COLUMN `duration_seconds` TEXT NULL");
        DB::statement("ALTER TABLE `shop_settings` MODIFY COLUMN `default_tax_rate` TEXT NULL");
        DB::statement("ALTER TABLE `shop_settings` MODIFY COLUMN `default_discount_value` TEXT NULL");
        DB::statement("ALTER TABLE `shop_settings` MODIFY COLUMN `rounding_precision` TEXT NULL");
        DB::statement("ALTER TABLE `shop_settings` MODIFY COLUMN `default_expiry_alert_days` TEXT NULL");
        DB::statement("ALTER TABLE `shop_settings` MODIFY COLUMN `default_supplier_return_window_days` TEXT NULL");
        DB::statement("ALTER TABLE `sms_automation_rules` MODIFY COLUMN `trigger_days` TEXT NULL");
        DB::statement("ALTER TABLE `sms_automation_rules` MODIFY COLUMN `repeat_days` TEXT NULL");
        DB::statement("ALTER TABLE `stock_movements` MODIFY COLUMN `quantity` TEXT NULL");
        DB::statement("ALTER TABLE `store_settings` MODIFY COLUMN `low_stock_threshold` TEXT NULL");
        DB::statement("ALTER TABLE `supplier_purchase_balances` MODIFY COLUMN `purchase_total` TEXT NULL");
        DB::statement("ALTER TABLE `supplier_purchase_balances` MODIFY COLUMN `paid_amount` TEXT NULL");
        DB::statement("ALTER TABLE `supplier_purchase_balances` MODIFY COLUMN `outstanding_amount` TEXT NULL");
        DB::statement("ALTER TABLE `transactions` MODIFY COLUMN `edit_count` TEXT NULL");
        DB::statement("ALTER TABLE `welcome_emails` MODIFY COLUMN `sent_count` TEXT NULL");
    }
};
