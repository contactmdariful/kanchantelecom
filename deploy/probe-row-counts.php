<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$tables = [
    'accounts_reset_snapshots','categories','customers','products','suppliers',
    'goods_receipts','inventory_ledger','goods_receipt_items','inventory_adjustments',
    'sales','inventory_movements','export_history','purchase_orders',
    'product_code_counters','inventory_batches','purchase_order_items',
    'purchase_drafts','inventory_serials','purchases','installments',
    'purchase_returns','inventory_drift_alerts','purchase_return_replacements',
    'landed_costs','sale_items','opening_stock','shop_impersonation_sessions',
    'product_images','shop_settings','pur_number_counters','sms_automation_rules',
    'purchase_items','purchase_return_items','store_settings',
    'supplier_purchase_balances','return_items','transactions','welcome_emails',
];

foreach ($tables as $t) {
    try {
        $count = DB::table($t)->count();
        printf("%-35s %d rows\n", $t, $count);
    } catch (\Throwable $e) {
        printf("%-35s ERROR: %s\n", $t, $e->getMessage());
    }
}
