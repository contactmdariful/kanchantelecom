<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

echo "Canonical-numeric-value checksums (immune to cosmetic decimal-padding differences):\n\n";

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`quantity` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`unit_cost` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`total_cost` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`gross_amount` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`discount_amount` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`net_amount` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`profit_amount` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`extra_line_cost` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`quantity` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `sale_items`");
    echo "sale_items: n={$r->n} checksum={$r->checksum} quantity_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "sale_items: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`quantity` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`discount` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`tax` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`subtotal` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`quantity` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `purchase_items`");
    echo "purchase_items: n={$r->n} checksum={$r->checksum} quantity_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "purchase_items: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`quantity_in` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`quantity_out` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`running_balance` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`unit_cost` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`total_cost` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`quantity_in` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `inventory_ledger`");
    echo "inventory_ledger: n={$r->n} checksum={$r->checksum} quantity_in_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "inventory_ledger: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`edit_count` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`edit_count` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `transactions`");
    echo "transactions: n={$r->n} checksum={$r->checksum} edit_count_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "transactions: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`other_charges` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`overall_discount` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`other_charges` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `purchases`");
    echo "purchases: n={$r->n} checksum={$r->checksum} other_charges_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "purchases: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`item_code` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`low_stock_limit` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`reorder_level` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`expiry_alert_days` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`item_code` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `products`");
    echo "products: n={$r->n} checksum={$r->checksum} item_code_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "products: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`credit_limit` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`opening_balance` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`credit_limit` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `customers`");
    echo "customers: n={$r->n} checksum={$r->checksum} credit_limit_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "customers: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`opening_balance` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`payment_terms_days` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`opening_balance` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `suppliers`");
    echo "suppliers: n={$r->n} checksum={$r->checksum} opening_balance_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "suppliers: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`customer_paid` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`change_amount` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`customer_paid` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `sales`");
    echo "sales: n={$r->n} checksum={$r->checksum} customer_paid_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "sales: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`total_amount` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`return_value` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`replacement_value` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`net_adjustment` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`credit_applied` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`cash_refund_amount` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`total_amount` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `purchase_returns`");
    echo "purchase_returns: n={$r->n} checksum={$r->checksum} total_amount_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "purchase_returns: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`original_unit_cost` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`original_unit_revenue` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`cogs_reversal` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`revenue_reversal` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`original_unit_cost` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `return_items`");
    echo "return_items: n={$r->n} checksum={$r->checksum} original_unit_cost_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "return_items: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`shop_id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`default_tax_rate` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`default_discount_value` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`rounding_precision` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`default_tax_rate` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `shop_settings`");
    echo "shop_settings: n={$r->n} checksum={$r->checksum} default_tax_rate_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "shop_settings: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`shop_id` AS CHAR), 'NULL'), '|', IFNULL(CAST(`supplier_id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`purchase_total` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`paid_amount` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`outstanding_amount` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`purchase_total` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `supplier_purchase_balances`");
    echo "supplier_purchase_balances: n={$r->n} checksum={$r->checksum} purchase_total_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "supplier_purchase_balances: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`received_qty` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`sold_qty` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`damaged_qty` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`returned_qty` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`expected_on_hand` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`actual_on_hand` AS DECIMAL(24,6)) AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`delta` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`received_qty` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `inventory_drift_alerts`");
    echo "inventory_drift_alerts: n={$r->n} checksum={$r->checksum} received_qty_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "inventory_drift_alerts: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`quantity` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`quantity` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `stock_movements`");
    echo "stock_movements: n={$r->n} checksum={$r->checksum} quantity_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "stock_movements: ERROR " . $e->getMessage() . "\n";
}

try {
    $r = DB::selectOne("SELECT COUNT(*) as n, SUM(CRC32(CONCAT(IFNULL(CAST(`id` AS CHAR), 'NULL'), '|', IFNULL(CAST(CAST(`display_order` AS DECIMAL(24,6)) AS CHAR), 'NULL')))) as checksum, SUM(CAST(CAST(`display_order` AS DECIMAL(24,6)) AS DECIMAL(24,6))) as col2_sum FROM `categories`");
    echo "categories: n={$r->n} checksum={$r->checksum} display_order_sum={$r->col2_sum}\n";
} catch (\Throwable $e) {
    echo "categories: ERROR " . $e->getMessage() . "\n";
}