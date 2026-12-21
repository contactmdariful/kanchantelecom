<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

echo "Checking all 103 UNMAPPED text columns for non-numeric or empty-string values...\n\n";

try {
    $bad = DB::table('accounts_reset_snapshots')
        ->whereNotNull('manual_count')
        ->where('manual_count', '!=', '')
        ->whereRaw("`manual_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('accounts_reset_snapshots')->whereNotNull('manual_count')->where('manual_count', '!=', '')
            ->whereRaw("`manual_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('manual_count');
        echo "NON-NUMERIC in accounts_reset_snapshots.manual_count: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('accounts_reset_snapshots')->where('manual_count', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in accounts_reset_snapshots.manual_count: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking accounts_reset_snapshots.manual_count: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('accounts_reset_snapshots')
        ->whereNotNull('recon_count')
        ->where('recon_count', '!=', '')
        ->whereRaw("`recon_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('accounts_reset_snapshots')->whereNotNull('recon_count')->where('recon_count', '!=', '')
            ->whereRaw("`recon_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('recon_count');
        echo "NON-NUMERIC in accounts_reset_snapshots.recon_count: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('accounts_reset_snapshots')->where('recon_count', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in accounts_reset_snapshots.recon_count: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking accounts_reset_snapshots.recon_count: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('categories')
        ->whereNotNull('display_order')
        ->where('display_order', '!=', '')
        ->whereRaw("`display_order` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('categories')->whereNotNull('display_order')->where('display_order', '!=', '')
            ->whereRaw("`display_order` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('display_order');
        echo "NON-NUMERIC in categories.display_order: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('categories')->where('display_order', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in categories.display_order: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking categories.display_order: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('customers')
        ->whereNotNull('credit_limit')
        ->where('credit_limit', '!=', '')
        ->whereRaw("`credit_limit` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('customers')->whereNotNull('credit_limit')->where('credit_limit', '!=', '')
            ->whereRaw("`credit_limit` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('credit_limit');
        echo "NON-NUMERIC in customers.credit_limit: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('customers')->where('credit_limit', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in customers.credit_limit: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking customers.credit_limit: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('customers')
        ->whereNotNull('opening_balance')
        ->where('opening_balance', '!=', '')
        ->whereRaw("`opening_balance` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('customers')->whereNotNull('opening_balance')->where('opening_balance', '!=', '')
            ->whereRaw("`opening_balance` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('opening_balance');
        echo "NON-NUMERIC in customers.opening_balance: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('customers')->where('opening_balance', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in customers.opening_balance: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking customers.opening_balance: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('products')
        ->whereNotNull('warranty_duration_months')
        ->where('warranty_duration_months', '!=', '')
        ->whereRaw("`warranty_duration_months` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('products')->whereNotNull('warranty_duration_months')->where('warranty_duration_months', '!=', '')
            ->whereRaw("`warranty_duration_months` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('warranty_duration_months');
        echo "NON-NUMERIC in products.warranty_duration_months: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('products')->where('warranty_duration_months', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in products.warranty_duration_months: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking products.warranty_duration_months: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('products')
        ->whereNotNull('low_stock_limit')
        ->where('low_stock_limit', '!=', '')
        ->whereRaw("`low_stock_limit` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('products')->whereNotNull('low_stock_limit')->where('low_stock_limit', '!=', '')
            ->whereRaw("`low_stock_limit` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('low_stock_limit');
        echo "NON-NUMERIC in products.low_stock_limit: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('products')->where('low_stock_limit', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in products.low_stock_limit: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking products.low_stock_limit: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('products')
        ->whereNotNull('reorder_level')
        ->where('reorder_level', '!=', '')
        ->whereRaw("`reorder_level` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('products')->whereNotNull('reorder_level')->where('reorder_level', '!=', '')
            ->whereRaw("`reorder_level` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('reorder_level');
        echo "NON-NUMERIC in products.reorder_level: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('products')->where('reorder_level', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in products.reorder_level: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking products.reorder_level: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('products')
        ->whereNotNull('warranty_duration')
        ->where('warranty_duration', '!=', '')
        ->whereRaw("`warranty_duration` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('products')->whereNotNull('warranty_duration')->where('warranty_duration', '!=', '')
            ->whereRaw("`warranty_duration` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('warranty_duration');
        echo "NON-NUMERIC in products.warranty_duration: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('products')->where('warranty_duration', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in products.warranty_duration: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking products.warranty_duration: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('products')
        ->whereNotNull('expiry_alert_days')
        ->where('expiry_alert_days', '!=', '')
        ->whereRaw("`expiry_alert_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('products')->whereNotNull('expiry_alert_days')->where('expiry_alert_days', '!=', '')
            ->whereRaw("`expiry_alert_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('expiry_alert_days');
        echo "NON-NUMERIC in products.expiry_alert_days: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('products')->where('expiry_alert_days', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in products.expiry_alert_days: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking products.expiry_alert_days: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('products')
        ->whereNotNull('supplier_return_window_days')
        ->where('supplier_return_window_days', '!=', '')
        ->whereRaw("`supplier_return_window_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('products')->whereNotNull('supplier_return_window_days')->where('supplier_return_window_days', '!=', '')
            ->whereRaw("`supplier_return_window_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('supplier_return_window_days');
        echo "NON-NUMERIC in products.supplier_return_window_days: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('products')->where('supplier_return_window_days', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in products.supplier_return_window_days: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking products.supplier_return_window_days: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('products')
        ->whereNotNull('item_code')
        ->where('item_code', '!=', '')
        ->whereRaw("`item_code` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('products')->whereNotNull('item_code')->where('item_code', '!=', '')
            ->whereRaw("`item_code` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('item_code');
        echo "NON-NUMERIC in products.item_code: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('products')->where('item_code', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in products.item_code: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking products.item_code: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('products')
        ->whereNotNull('low_stock_threshold')
        ->where('low_stock_threshold', '!=', '')
        ->whereRaw("`low_stock_threshold` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('products')->whereNotNull('low_stock_threshold')->where('low_stock_threshold', '!=', '')
            ->whereRaw("`low_stock_threshold` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('low_stock_threshold');
        echo "NON-NUMERIC in products.low_stock_threshold: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('products')->where('low_stock_threshold', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in products.low_stock_threshold: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking products.low_stock_threshold: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('sales')
        ->whereNotNull('customer_paid')
        ->where('customer_paid', '!=', '')
        ->whereRaw("`customer_paid` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('sales')->whereNotNull('customer_paid')->where('customer_paid', '!=', '')
            ->whereRaw("`customer_paid` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('customer_paid');
        echo "NON-NUMERIC in sales.customer_paid: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('sales')->where('customer_paid', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in sales.customer_paid: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking sales.customer_paid: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('sales')
        ->whereNotNull('change_amount')
        ->where('change_amount', '!=', '')
        ->whereRaw("`change_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('sales')->whereNotNull('change_amount')->where('change_amount', '!=', '')
            ->whereRaw("`change_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('change_amount');
        echo "NON-NUMERIC in sales.change_amount: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('sales')->where('change_amount', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in sales.change_amount: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking sales.change_amount: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('export_history')
        ->whereNotNull('row_count')
        ->where('row_count', '!=', '')
        ->whereRaw("`row_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('export_history')->whereNotNull('row_count')->where('row_count', '!=', '')
            ->whereRaw("`row_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('row_count');
        echo "NON-NUMERIC in export_history.row_count: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('export_history')->where('row_count', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in export_history.row_count: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking export_history.row_count: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('suppliers')
        ->whereNotNull('payment_terms_days')
        ->where('payment_terms_days', '!=', '')
        ->whereRaw("`payment_terms_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('suppliers')->whereNotNull('payment_terms_days')->where('payment_terms_days', '!=', '')
            ->whereRaw("`payment_terms_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('payment_terms_days');
        echo "NON-NUMERIC in suppliers.payment_terms_days: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('suppliers')->where('payment_terms_days', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in suppliers.payment_terms_days: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking suppliers.payment_terms_days: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('suppliers')
        ->whereNotNull('opening_balance')
        ->where('opening_balance', '!=', '')
        ->whereRaw("`opening_balance` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('suppliers')->whereNotNull('opening_balance')->where('opening_balance', '!=', '')
            ->whereRaw("`opening_balance` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('opening_balance');
        echo "NON-NUMERIC in suppliers.opening_balance: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('suppliers')->where('opening_balance', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in suppliers.opening_balance: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking suppliers.opening_balance: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_orders')
        ->whereNotNull('subtotal')
        ->where('subtotal', '!=', '')
        ->whereRaw("`subtotal` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_orders')->whereNotNull('subtotal')->where('subtotal', '!=', '')
            ->whereRaw("`subtotal` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('subtotal');
        echo "NON-NUMERIC in purchase_orders.subtotal: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_orders')->where('subtotal', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_orders.subtotal: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_orders.subtotal: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_orders')
        ->whereNotNull('discount_total')
        ->where('discount_total', '!=', '')
        ->whereRaw("`discount_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_orders')->whereNotNull('discount_total')->where('discount_total', '!=', '')
            ->whereRaw("`discount_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('discount_total');
        echo "NON-NUMERIC in purchase_orders.discount_total: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_orders')->where('discount_total', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_orders.discount_total: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_orders.discount_total: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_orders')
        ->whereNotNull('tax_total')
        ->where('tax_total', '!=', '')
        ->whereRaw("`tax_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_orders')->whereNotNull('tax_total')->where('tax_total', '!=', '')
            ->whereRaw("`tax_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('tax_total');
        echo "NON-NUMERIC in purchase_orders.tax_total: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_orders')->where('tax_total', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_orders.tax_total: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_orders.tax_total: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_orders')
        ->whereNotNull('grand_total')
        ->where('grand_total', '!=', '')
        ->whereRaw("`grand_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_orders')->whereNotNull('grand_total')->where('grand_total', '!=', '')
            ->whereRaw("`grand_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('grand_total');
        echo "NON-NUMERIC in purchase_orders.grand_total: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_orders')->where('grand_total', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_orders.grand_total: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_orders.grand_total: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('goods_receipts')
        ->whereNotNull('subtotal')
        ->where('subtotal', '!=', '')
        ->whereRaw("`subtotal` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('goods_receipts')->whereNotNull('subtotal')->where('subtotal', '!=', '')
            ->whereRaw("`subtotal` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('subtotal');
        echo "NON-NUMERIC in goods_receipts.subtotal: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('goods_receipts')->where('subtotal', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in goods_receipts.subtotal: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking goods_receipts.subtotal: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('goods_receipts')
        ->whereNotNull('landed_cost_total')
        ->where('landed_cost_total', '!=', '')
        ->whereRaw("`landed_cost_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('goods_receipts')->whereNotNull('landed_cost_total')->where('landed_cost_total', '!=', '')
            ->whereRaw("`landed_cost_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('landed_cost_total');
        echo "NON-NUMERIC in goods_receipts.landed_cost_total: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('goods_receipts')->where('landed_cost_total', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in goods_receipts.landed_cost_total: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking goods_receipts.landed_cost_total: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('goods_receipts')
        ->whereNotNull('grand_total')
        ->where('grand_total', '!=', '')
        ->whereRaw("`grand_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('goods_receipts')->whereNotNull('grand_total')->where('grand_total', '!=', '')
            ->whereRaw("`grand_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('grand_total');
        echo "NON-NUMERIC in goods_receipts.grand_total: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('goods_receipts')->where('grand_total', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in goods_receipts.grand_total: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking goods_receipts.grand_total: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_batches')
        ->whereNotNull('unit_cost')
        ->where('unit_cost', '!=', '')
        ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_batches')->whereNotNull('unit_cost')->where('unit_cost', '!=', '')
            ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('unit_cost');
        echo "NON-NUMERIC in inventory_batches.unit_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_batches')->where('unit_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_batches.unit_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_batches.unit_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_batches')
        ->whereNotNull('quantity_received')
        ->where('quantity_received', '!=', '')
        ->whereRaw("`quantity_received` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_batches')->whereNotNull('quantity_received')->where('quantity_received', '!=', '')
            ->whereRaw("`quantity_received` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('quantity_received');
        echo "NON-NUMERIC in inventory_batches.quantity_received: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_batches')->where('quantity_received', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_batches.quantity_received: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_batches.quantity_received: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_ledger')
        ->whereNotNull('quantity_in')
        ->where('quantity_in', '!=', '')
        ->whereRaw("`quantity_in` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_ledger')->whereNotNull('quantity_in')->where('quantity_in', '!=', '')
            ->whereRaw("`quantity_in` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('quantity_in');
        echo "NON-NUMERIC in inventory_ledger.quantity_in: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_ledger')->where('quantity_in', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_ledger.quantity_in: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_ledger.quantity_in: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_ledger')
        ->whereNotNull('quantity_out')
        ->where('quantity_out', '!=', '')
        ->whereRaw("`quantity_out` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_ledger')->whereNotNull('quantity_out')->where('quantity_out', '!=', '')
            ->whereRaw("`quantity_out` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('quantity_out');
        echo "NON-NUMERIC in inventory_ledger.quantity_out: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_ledger')->where('quantity_out', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_ledger.quantity_out: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_ledger.quantity_out: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_ledger')
        ->whereNotNull('running_balance')
        ->where('running_balance', '!=', '')
        ->whereRaw("`running_balance` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_ledger')->whereNotNull('running_balance')->where('running_balance', '!=', '')
            ->whereRaw("`running_balance` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('running_balance');
        echo "NON-NUMERIC in inventory_ledger.running_balance: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_ledger')->where('running_balance', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_ledger.running_balance: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_ledger.running_balance: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_ledger')
        ->whereNotNull('unit_cost')
        ->where('unit_cost', '!=', '')
        ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_ledger')->whereNotNull('unit_cost')->where('unit_cost', '!=', '')
            ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('unit_cost');
        echo "NON-NUMERIC in inventory_ledger.unit_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_ledger')->where('unit_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_ledger.unit_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_ledger.unit_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_ledger')
        ->whereNotNull('total_cost')
        ->where('total_cost', '!=', '')
        ->whereRaw("`total_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_ledger')->whereNotNull('total_cost')->where('total_cost', '!=', '')
            ->whereRaw("`total_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('total_cost');
        echo "NON-NUMERIC in inventory_ledger.total_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_ledger')->where('total_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_ledger.total_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_ledger.total_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_order_items')
        ->whereNotNull('quantity')
        ->where('quantity', '!=', '')
        ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_order_items')->whereNotNull('quantity')->where('quantity', '!=', '')
            ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('quantity');
        echo "NON-NUMERIC in purchase_order_items.quantity: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_order_items')->where('quantity', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_order_items.quantity: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_order_items.quantity: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_order_items')
        ->whereNotNull('unit_cost')
        ->where('unit_cost', '!=', '')
        ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_order_items')->whereNotNull('unit_cost')->where('unit_cost', '!=', '')
            ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('unit_cost');
        echo "NON-NUMERIC in purchase_order_items.unit_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_order_items')->where('unit_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_order_items.unit_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_order_items.unit_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_order_items')
        ->whereNotNull('discount')
        ->where('discount', '!=', '')
        ->whereRaw("`discount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_order_items')->whereNotNull('discount')->where('discount', '!=', '')
            ->whereRaw("`discount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('discount');
        echo "NON-NUMERIC in purchase_order_items.discount: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_order_items')->where('discount', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_order_items.discount: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_order_items.discount: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_order_items')
        ->whereNotNull('tax')
        ->where('tax', '!=', '')
        ->whereRaw("`tax` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_order_items')->whereNotNull('tax')->where('tax', '!=', '')
            ->whereRaw("`tax` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('tax');
        echo "NON-NUMERIC in purchase_order_items.tax: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_order_items')->where('tax', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_order_items.tax: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_order_items.tax: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_order_items')
        ->whereNotNull('line_total')
        ->where('line_total', '!=', '')
        ->whereRaw("`line_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_order_items')->whereNotNull('line_total')->where('line_total', '!=', '')
            ->whereRaw("`line_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('line_total');
        echo "NON-NUMERIC in purchase_order_items.line_total: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_order_items')->where('line_total', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_order_items.line_total: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_order_items.line_total: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_order_items')
        ->whereNotNull('quantity_received')
        ->where('quantity_received', '!=', '')
        ->whereRaw("`quantity_received` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_order_items')->whereNotNull('quantity_received')->where('quantity_received', '!=', '')
            ->whereRaw("`quantity_received` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('quantity_received');
        echo "NON-NUMERIC in purchase_order_items.quantity_received: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_order_items')->where('quantity_received', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_order_items.quantity_received: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_order_items.quantity_received: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('goods_receipt_items')
        ->whereNotNull('quantity_received')
        ->where('quantity_received', '!=', '')
        ->whereRaw("`quantity_received` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('goods_receipt_items')->whereNotNull('quantity_received')->where('quantity_received', '!=', '')
            ->whereRaw("`quantity_received` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('quantity_received');
        echo "NON-NUMERIC in goods_receipt_items.quantity_received: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('goods_receipt_items')->where('quantity_received', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in goods_receipt_items.quantity_received: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking goods_receipt_items.quantity_received: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('goods_receipt_items')
        ->whereNotNull('unit_cost')
        ->where('unit_cost', '!=', '')
        ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('goods_receipt_items')->whereNotNull('unit_cost')->where('unit_cost', '!=', '')
            ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('unit_cost');
        echo "NON-NUMERIC in goods_receipt_items.unit_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('goods_receipt_items')->where('unit_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in goods_receipt_items.unit_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking goods_receipt_items.unit_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('goods_receipt_items')
        ->whereNotNull('effective_unit_cost')
        ->where('effective_unit_cost', '!=', '')
        ->whereRaw("`effective_unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('goods_receipt_items')->whereNotNull('effective_unit_cost')->where('effective_unit_cost', '!=', '')
            ->whereRaw("`effective_unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('effective_unit_cost');
        echo "NON-NUMERIC in goods_receipt_items.effective_unit_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('goods_receipt_items')->where('effective_unit_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in goods_receipt_items.effective_unit_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking goods_receipt_items.effective_unit_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_serials')
        ->whereNotNull('unit_cost')
        ->where('unit_cost', '!=', '')
        ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_serials')->whereNotNull('unit_cost')->where('unit_cost', '!=', '')
            ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('unit_cost');
        echo "NON-NUMERIC in inventory_serials.unit_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_serials')->where('unit_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_serials.unit_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_serials.unit_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('installments')
        ->whereNotNull('installment_count')
        ->where('installment_count', '!=', '')
        ->whereRaw("`installment_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('installments')->whereNotNull('installment_count')->where('installment_count', '!=', '')
            ->whereRaw("`installment_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('installment_count');
        echo "NON-NUMERIC in installments.installment_count: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('installments')->where('installment_count', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in installments.installment_count: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking installments.installment_count: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_adjustments')
        ->whereNotNull('quantity')
        ->where('quantity', '!=', '')
        ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_adjustments')->whereNotNull('quantity')->where('quantity', '!=', '')
            ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('quantity');
        echo "NON-NUMERIC in inventory_adjustments.quantity: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_adjustments')->where('quantity', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_adjustments.quantity: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_adjustments.quantity: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_adjustments')
        ->whereNotNull('unit_cost')
        ->where('unit_cost', '!=', '')
        ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_adjustments')->whereNotNull('unit_cost')->where('unit_cost', '!=', '')
            ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('unit_cost');
        echo "NON-NUMERIC in inventory_adjustments.unit_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_adjustments')->where('unit_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_adjustments.unit_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_adjustments.unit_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_drift_alerts')
        ->whereNotNull('received_qty')
        ->where('received_qty', '!=', '')
        ->whereRaw("`received_qty` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_drift_alerts')->whereNotNull('received_qty')->where('received_qty', '!=', '')
            ->whereRaw("`received_qty` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('received_qty');
        echo "NON-NUMERIC in inventory_drift_alerts.received_qty: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_drift_alerts')->where('received_qty', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_drift_alerts.received_qty: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_drift_alerts.received_qty: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_drift_alerts')
        ->whereNotNull('sold_qty')
        ->where('sold_qty', '!=', '')
        ->whereRaw("`sold_qty` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_drift_alerts')->whereNotNull('sold_qty')->where('sold_qty', '!=', '')
            ->whereRaw("`sold_qty` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('sold_qty');
        echo "NON-NUMERIC in inventory_drift_alerts.sold_qty: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_drift_alerts')->where('sold_qty', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_drift_alerts.sold_qty: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_drift_alerts.sold_qty: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_drift_alerts')
        ->whereNotNull('damaged_qty')
        ->where('damaged_qty', '!=', '')
        ->whereRaw("`damaged_qty` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_drift_alerts')->whereNotNull('damaged_qty')->where('damaged_qty', '!=', '')
            ->whereRaw("`damaged_qty` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('damaged_qty');
        echo "NON-NUMERIC in inventory_drift_alerts.damaged_qty: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_drift_alerts')->where('damaged_qty', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_drift_alerts.damaged_qty: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_drift_alerts.damaged_qty: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_drift_alerts')
        ->whereNotNull('returned_qty')
        ->where('returned_qty', '!=', '')
        ->whereRaw("`returned_qty` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_drift_alerts')->whereNotNull('returned_qty')->where('returned_qty', '!=', '')
            ->whereRaw("`returned_qty` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('returned_qty');
        echo "NON-NUMERIC in inventory_drift_alerts.returned_qty: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_drift_alerts')->where('returned_qty', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_drift_alerts.returned_qty: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_drift_alerts.returned_qty: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_drift_alerts')
        ->whereNotNull('expected_on_hand')
        ->where('expected_on_hand', '!=', '')
        ->whereRaw("`expected_on_hand` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_drift_alerts')->whereNotNull('expected_on_hand')->where('expected_on_hand', '!=', '')
            ->whereRaw("`expected_on_hand` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('expected_on_hand');
        echo "NON-NUMERIC in inventory_drift_alerts.expected_on_hand: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_drift_alerts')->where('expected_on_hand', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_drift_alerts.expected_on_hand: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_drift_alerts.expected_on_hand: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_drift_alerts')
        ->whereNotNull('actual_on_hand')
        ->where('actual_on_hand', '!=', '')
        ->whereRaw("`actual_on_hand` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_drift_alerts')->whereNotNull('actual_on_hand')->where('actual_on_hand', '!=', '')
            ->whereRaw("`actual_on_hand` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('actual_on_hand');
        echo "NON-NUMERIC in inventory_drift_alerts.actual_on_hand: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_drift_alerts')->where('actual_on_hand', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_drift_alerts.actual_on_hand: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_drift_alerts.actual_on_hand: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_drift_alerts')
        ->whereNotNull('delta')
        ->where('delta', '!=', '')
        ->whereRaw("`delta` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_drift_alerts')->whereNotNull('delta')->where('delta', '!=', '')
            ->whereRaw("`delta` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('delta');
        echo "NON-NUMERIC in inventory_drift_alerts.delta: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_drift_alerts')->where('delta', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_drift_alerts.delta: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_drift_alerts.delta: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('inventory_movements')
        ->whereNotNull('quantity')
        ->where('quantity', '!=', '')
        ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('inventory_movements')->whereNotNull('quantity')->where('quantity', '!=', '')
            ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('quantity');
        echo "NON-NUMERIC in inventory_movements.quantity: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('inventory_movements')->where('quantity', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in inventory_movements.quantity: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking inventory_movements.quantity: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('landed_costs')
        ->whereNotNull('amount')
        ->where('amount', '!=', '')
        ->whereRaw("`amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('landed_costs')->whereNotNull('amount')->where('amount', '!=', '')
            ->whereRaw("`amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('amount');
        echo "NON-NUMERIC in landed_costs.amount: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('landed_costs')->where('amount', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in landed_costs.amount: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking landed_costs.amount: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('opening_stock')
        ->whereNotNull('opening_quantity')
        ->where('opening_quantity', '!=', '')
        ->whereRaw("`opening_quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('opening_stock')->whereNotNull('opening_quantity')->where('opening_quantity', '!=', '')
            ->whereRaw("`opening_quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('opening_quantity');
        echo "NON-NUMERIC in opening_stock.opening_quantity: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('opening_stock')->where('opening_quantity', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in opening_stock.opening_quantity: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking opening_stock.opening_quantity: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('opening_stock')
        ->whereNotNull('opening_unit_cost')
        ->where('opening_unit_cost', '!=', '')
        ->whereRaw("`opening_unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('opening_stock')->whereNotNull('opening_unit_cost')->where('opening_unit_cost', '!=', '')
            ->whereRaw("`opening_unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('opening_unit_cost');
        echo "NON-NUMERIC in opening_stock.opening_unit_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('opening_stock')->where('opening_unit_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in opening_stock.opening_unit_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking opening_stock.opening_unit_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('product_code_counters')
        ->whereNotNull('next_value')
        ->where('next_value', '!=', '')
        ->whereRaw("`next_value` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('product_code_counters')->whereNotNull('next_value')->where('next_value', '!=', '')
            ->whereRaw("`next_value` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('next_value');
        echo "NON-NUMERIC in product_code_counters.next_value: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('product_code_counters')->where('next_value', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in product_code_counters.next_value: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking product_code_counters.next_value: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('product_images')
        ->whereNotNull('display_order')
        ->where('display_order', '!=', '')
        ->whereRaw("`display_order` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('product_images')->whereNotNull('display_order')->where('display_order', '!=', '')
            ->whereRaw("`display_order` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('display_order');
        echo "NON-NUMERIC in product_images.display_order: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('product_images')->where('display_order', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in product_images.display_order: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking product_images.display_order: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('pur_number_counters')
        ->whereNotNull('next_seq')
        ->where('next_seq', '!=', '')
        ->whereRaw("`next_seq` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('pur_number_counters')->whereNotNull('next_seq')->where('next_seq', '!=', '')
            ->whereRaw("`next_seq` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('next_seq');
        echo "NON-NUMERIC in pur_number_counters.next_seq: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('pur_number_counters')->where('next_seq', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in pur_number_counters.next_seq: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking pur_number_counters.next_seq: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_drafts')
        ->whereNotNull('item_count')
        ->where('item_count', '!=', '')
        ->whereRaw("`item_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_drafts')->whereNotNull('item_count')->where('item_count', '!=', '')
            ->whereRaw("`item_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('item_count');
        echo "NON-NUMERIC in purchase_drafts.item_count: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_drafts')->where('item_count', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_drafts.item_count: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_drafts.item_count: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchases')
        ->whereNotNull('other_charges')
        ->where('other_charges', '!=', '')
        ->whereRaw("`other_charges` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchases')->whereNotNull('other_charges')->where('other_charges', '!=', '')
            ->whereRaw("`other_charges` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('other_charges');
        echo "NON-NUMERIC in purchases.other_charges: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchases')->where('other_charges', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchases.other_charges: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchases.other_charges: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchases')
        ->whereNotNull('overall_discount')
        ->where('overall_discount', '!=', '')
        ->whereRaw("`overall_discount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchases')->whereNotNull('overall_discount')->where('overall_discount', '!=', '')
            ->whereRaw("`overall_discount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('overall_discount');
        echo "NON-NUMERIC in purchases.overall_discount: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchases')->where('overall_discount', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchases.overall_discount: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchases.overall_discount: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_items')
        ->whereNotNull('quantity')
        ->where('quantity', '!=', '')
        ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_items')->whereNotNull('quantity')->where('quantity', '!=', '')
            ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('quantity');
        echo "NON-NUMERIC in purchase_items.quantity: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_items')->where('quantity', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_items.quantity: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_items.quantity: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_items')
        ->whereNotNull('discount')
        ->where('discount', '!=', '')
        ->whereRaw("`discount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_items')->whereNotNull('discount')->where('discount', '!=', '')
            ->whereRaw("`discount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('discount');
        echo "NON-NUMERIC in purchase_items.discount: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_items')->where('discount', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_items.discount: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_items.discount: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_items')
        ->whereNotNull('tax')
        ->where('tax', '!=', '')
        ->whereRaw("`tax` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_items')->whereNotNull('tax')->where('tax', '!=', '')
            ->whereRaw("`tax` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('tax');
        echo "NON-NUMERIC in purchase_items.tax: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_items')->where('tax', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_items.tax: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_items.tax: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_items')
        ->whereNotNull('subtotal')
        ->where('subtotal', '!=', '')
        ->whereRaw("`subtotal` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_items')->whereNotNull('subtotal')->where('subtotal', '!=', '')
            ->whereRaw("`subtotal` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('subtotal');
        echo "NON-NUMERIC in purchase_items.subtotal: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_items')->where('subtotal', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_items.subtotal: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_items.subtotal: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_returns')
        ->whereNotNull('total_amount')
        ->where('total_amount', '!=', '')
        ->whereRaw("`total_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_returns')->whereNotNull('total_amount')->where('total_amount', '!=', '')
            ->whereRaw("`total_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('total_amount');
        echo "NON-NUMERIC in purchase_returns.total_amount: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_returns')->where('total_amount', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_returns.total_amount: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_returns.total_amount: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_returns')
        ->whereNotNull('return_value')
        ->where('return_value', '!=', '')
        ->whereRaw("`return_value` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_returns')->whereNotNull('return_value')->where('return_value', '!=', '')
            ->whereRaw("`return_value` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('return_value');
        echo "NON-NUMERIC in purchase_returns.return_value: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_returns')->where('return_value', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_returns.return_value: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_returns.return_value: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_returns')
        ->whereNotNull('replacement_value')
        ->where('replacement_value', '!=', '')
        ->whereRaw("`replacement_value` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_returns')->whereNotNull('replacement_value')->where('replacement_value', '!=', '')
            ->whereRaw("`replacement_value` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('replacement_value');
        echo "NON-NUMERIC in purchase_returns.replacement_value: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_returns')->where('replacement_value', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_returns.replacement_value: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_returns.replacement_value: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_returns')
        ->whereNotNull('net_adjustment')
        ->where('net_adjustment', '!=', '')
        ->whereRaw("`net_adjustment` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_returns')->whereNotNull('net_adjustment')->where('net_adjustment', '!=', '')
            ->whereRaw("`net_adjustment` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('net_adjustment');
        echo "NON-NUMERIC in purchase_returns.net_adjustment: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_returns')->where('net_adjustment', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_returns.net_adjustment: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_returns.net_adjustment: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_returns')
        ->whereNotNull('credit_applied')
        ->where('credit_applied', '!=', '')
        ->whereRaw("`credit_applied` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_returns')->whereNotNull('credit_applied')->where('credit_applied', '!=', '')
            ->whereRaw("`credit_applied` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('credit_applied');
        echo "NON-NUMERIC in purchase_returns.credit_applied: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_returns')->where('credit_applied', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_returns.credit_applied: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_returns.credit_applied: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_returns')
        ->whereNotNull('cash_refund_amount')
        ->where('cash_refund_amount', '!=', '')
        ->whereRaw("`cash_refund_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_returns')->whereNotNull('cash_refund_amount')->where('cash_refund_amount', '!=', '')
            ->whereRaw("`cash_refund_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('cash_refund_amount');
        echo "NON-NUMERIC in purchase_returns.cash_refund_amount: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_returns')->where('cash_refund_amount', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_returns.cash_refund_amount: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_returns.cash_refund_amount: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_return_items')
        ->whereNotNull('quantity')
        ->where('quantity', '!=', '')
        ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_return_items')->whereNotNull('quantity')->where('quantity', '!=', '')
            ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('quantity');
        echo "NON-NUMERIC in purchase_return_items.quantity: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_return_items')->where('quantity', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_return_items.quantity: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_return_items.quantity: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_return_items')
        ->whereNotNull('unit_cost')
        ->where('unit_cost', '!=', '')
        ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_return_items')->whereNotNull('unit_cost')->where('unit_cost', '!=', '')
            ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('unit_cost');
        echo "NON-NUMERIC in purchase_return_items.unit_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_return_items')->where('unit_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_return_items.unit_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_return_items.unit_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_return_replacements')
        ->whereNotNull('quantity')
        ->where('quantity', '!=', '')
        ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_return_replacements')->whereNotNull('quantity')->where('quantity', '!=', '')
            ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('quantity');
        echo "NON-NUMERIC in purchase_return_replacements.quantity: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_return_replacements')->where('quantity', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_return_replacements.quantity: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_return_replacements.quantity: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('purchase_return_replacements')
        ->whereNotNull('unit_cost')
        ->where('unit_cost', '!=', '')
        ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('purchase_return_replacements')->whereNotNull('unit_cost')->where('unit_cost', '!=', '')
            ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('unit_cost');
        echo "NON-NUMERIC in purchase_return_replacements.unit_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('purchase_return_replacements')->where('unit_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in purchase_return_replacements.unit_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking purchase_return_replacements.unit_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('sale_items')
        ->whereNotNull('quantity')
        ->where('quantity', '!=', '')
        ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('sale_items')->whereNotNull('quantity')->where('quantity', '!=', '')
            ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('quantity');
        echo "NON-NUMERIC in sale_items.quantity: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('sale_items')->where('quantity', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in sale_items.quantity: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking sale_items.quantity: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('sale_items')
        ->whereNotNull('extra_line_cost')
        ->where('extra_line_cost', '!=', '')
        ->whereRaw("`extra_line_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('sale_items')->whereNotNull('extra_line_cost')->where('extra_line_cost', '!=', '')
            ->whereRaw("`extra_line_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('extra_line_cost');
        echo "NON-NUMERIC in sale_items.extra_line_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('sale_items')->where('extra_line_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in sale_items.extra_line_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking sale_items.extra_line_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('sale_items')
        ->whereNotNull('unit_cost')
        ->where('unit_cost', '!=', '')
        ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('sale_items')->whereNotNull('unit_cost')->where('unit_cost', '!=', '')
            ->whereRaw("`unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('unit_cost');
        echo "NON-NUMERIC in sale_items.unit_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('sale_items')->where('unit_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in sale_items.unit_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking sale_items.unit_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('sale_items')
        ->whereNotNull('total_cost')
        ->where('total_cost', '!=', '')
        ->whereRaw("`total_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('sale_items')->whereNotNull('total_cost')->where('total_cost', '!=', '')
            ->whereRaw("`total_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('total_cost');
        echo "NON-NUMERIC in sale_items.total_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('sale_items')->where('total_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in sale_items.total_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking sale_items.total_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('sale_items')
        ->whereNotNull('gross_amount')
        ->where('gross_amount', '!=', '')
        ->whereRaw("`gross_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('sale_items')->whereNotNull('gross_amount')->where('gross_amount', '!=', '')
            ->whereRaw("`gross_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('gross_amount');
        echo "NON-NUMERIC in sale_items.gross_amount: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('sale_items')->where('gross_amount', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in sale_items.gross_amount: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking sale_items.gross_amount: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('sale_items')
        ->whereNotNull('discount_amount')
        ->where('discount_amount', '!=', '')
        ->whereRaw("`discount_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('sale_items')->whereNotNull('discount_amount')->where('discount_amount', '!=', '')
            ->whereRaw("`discount_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('discount_amount');
        echo "NON-NUMERIC in sale_items.discount_amount: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('sale_items')->where('discount_amount', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in sale_items.discount_amount: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking sale_items.discount_amount: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('sale_items')
        ->whereNotNull('net_amount')
        ->where('net_amount', '!=', '')
        ->whereRaw("`net_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('sale_items')->whereNotNull('net_amount')->where('net_amount', '!=', '')
            ->whereRaw("`net_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('net_amount');
        echo "NON-NUMERIC in sale_items.net_amount: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('sale_items')->where('net_amount', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in sale_items.net_amount: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking sale_items.net_amount: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('sale_items')
        ->whereNotNull('profit_amount')
        ->where('profit_amount', '!=', '')
        ->whereRaw("`profit_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('sale_items')->whereNotNull('profit_amount')->where('profit_amount', '!=', '')
            ->whereRaw("`profit_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('profit_amount');
        echo "NON-NUMERIC in sale_items.profit_amount: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('sale_items')->where('profit_amount', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in sale_items.profit_amount: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking sale_items.profit_amount: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('return_items')
        ->whereNotNull('original_unit_cost')
        ->where('original_unit_cost', '!=', '')
        ->whereRaw("`original_unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('return_items')->whereNotNull('original_unit_cost')->where('original_unit_cost', '!=', '')
            ->whereRaw("`original_unit_cost` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('original_unit_cost');
        echo "NON-NUMERIC in return_items.original_unit_cost: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('return_items')->where('original_unit_cost', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in return_items.original_unit_cost: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking return_items.original_unit_cost: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('return_items')
        ->whereNotNull('original_unit_revenue')
        ->where('original_unit_revenue', '!=', '')
        ->whereRaw("`original_unit_revenue` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('return_items')->whereNotNull('original_unit_revenue')->where('original_unit_revenue', '!=', '')
            ->whereRaw("`original_unit_revenue` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('original_unit_revenue');
        echo "NON-NUMERIC in return_items.original_unit_revenue: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('return_items')->where('original_unit_revenue', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in return_items.original_unit_revenue: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking return_items.original_unit_revenue: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('return_items')
        ->whereNotNull('cogs_reversal')
        ->where('cogs_reversal', '!=', '')
        ->whereRaw("`cogs_reversal` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('return_items')->whereNotNull('cogs_reversal')->where('cogs_reversal', '!=', '')
            ->whereRaw("`cogs_reversal` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('cogs_reversal');
        echo "NON-NUMERIC in return_items.cogs_reversal: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('return_items')->where('cogs_reversal', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in return_items.cogs_reversal: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking return_items.cogs_reversal: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('return_items')
        ->whereNotNull('revenue_reversal')
        ->where('revenue_reversal', '!=', '')
        ->whereRaw("`revenue_reversal` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('return_items')->whereNotNull('revenue_reversal')->where('revenue_reversal', '!=', '')
            ->whereRaw("`revenue_reversal` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('revenue_reversal');
        echo "NON-NUMERIC in return_items.revenue_reversal: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('return_items')->where('revenue_reversal', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in return_items.revenue_reversal: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking return_items.revenue_reversal: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('shop_impersonation_sessions')
        ->whereNotNull('duration_seconds')
        ->where('duration_seconds', '!=', '')
        ->whereRaw("`duration_seconds` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('shop_impersonation_sessions')->whereNotNull('duration_seconds')->where('duration_seconds', '!=', '')
            ->whereRaw("`duration_seconds` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('duration_seconds');
        echo "NON-NUMERIC in shop_impersonation_sessions.duration_seconds: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('shop_impersonation_sessions')->where('duration_seconds', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in shop_impersonation_sessions.duration_seconds: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking shop_impersonation_sessions.duration_seconds: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('shop_settings')
        ->whereNotNull('default_tax_rate')
        ->where('default_tax_rate', '!=', '')
        ->whereRaw("`default_tax_rate` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('shop_settings')->whereNotNull('default_tax_rate')->where('default_tax_rate', '!=', '')
            ->whereRaw("`default_tax_rate` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('default_tax_rate');
        echo "NON-NUMERIC in shop_settings.default_tax_rate: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('shop_settings')->where('default_tax_rate', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in shop_settings.default_tax_rate: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking shop_settings.default_tax_rate: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('shop_settings')
        ->whereNotNull('default_discount_value')
        ->where('default_discount_value', '!=', '')
        ->whereRaw("`default_discount_value` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('shop_settings')->whereNotNull('default_discount_value')->where('default_discount_value', '!=', '')
            ->whereRaw("`default_discount_value` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('default_discount_value');
        echo "NON-NUMERIC in shop_settings.default_discount_value: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('shop_settings')->where('default_discount_value', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in shop_settings.default_discount_value: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking shop_settings.default_discount_value: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('shop_settings')
        ->whereNotNull('rounding_precision')
        ->where('rounding_precision', '!=', '')
        ->whereRaw("`rounding_precision` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('shop_settings')->whereNotNull('rounding_precision')->where('rounding_precision', '!=', '')
            ->whereRaw("`rounding_precision` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('rounding_precision');
        echo "NON-NUMERIC in shop_settings.rounding_precision: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('shop_settings')->where('rounding_precision', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in shop_settings.rounding_precision: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking shop_settings.rounding_precision: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('shop_settings')
        ->whereNotNull('default_expiry_alert_days')
        ->where('default_expiry_alert_days', '!=', '')
        ->whereRaw("`default_expiry_alert_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('shop_settings')->whereNotNull('default_expiry_alert_days')->where('default_expiry_alert_days', '!=', '')
            ->whereRaw("`default_expiry_alert_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('default_expiry_alert_days');
        echo "NON-NUMERIC in shop_settings.default_expiry_alert_days: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('shop_settings')->where('default_expiry_alert_days', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in shop_settings.default_expiry_alert_days: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking shop_settings.default_expiry_alert_days: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('shop_settings')
        ->whereNotNull('default_supplier_return_window_days')
        ->where('default_supplier_return_window_days', '!=', '')
        ->whereRaw("`default_supplier_return_window_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('shop_settings')->whereNotNull('default_supplier_return_window_days')->where('default_supplier_return_window_days', '!=', '')
            ->whereRaw("`default_supplier_return_window_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('default_supplier_return_window_days');
        echo "NON-NUMERIC in shop_settings.default_supplier_return_window_days: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('shop_settings')->where('default_supplier_return_window_days', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in shop_settings.default_supplier_return_window_days: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking shop_settings.default_supplier_return_window_days: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('sms_automation_rules')
        ->whereNotNull('trigger_days')
        ->where('trigger_days', '!=', '')
        ->whereRaw("`trigger_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('sms_automation_rules')->whereNotNull('trigger_days')->where('trigger_days', '!=', '')
            ->whereRaw("`trigger_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('trigger_days');
        echo "NON-NUMERIC in sms_automation_rules.trigger_days: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('sms_automation_rules')->where('trigger_days', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in sms_automation_rules.trigger_days: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking sms_automation_rules.trigger_days: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('sms_automation_rules')
        ->whereNotNull('repeat_days')
        ->where('repeat_days', '!=', '')
        ->whereRaw("`repeat_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('sms_automation_rules')->whereNotNull('repeat_days')->where('repeat_days', '!=', '')
            ->whereRaw("`repeat_days` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('repeat_days');
        echo "NON-NUMERIC in sms_automation_rules.repeat_days: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('sms_automation_rules')->where('repeat_days', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in sms_automation_rules.repeat_days: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking sms_automation_rules.repeat_days: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('stock_movements')
        ->whereNotNull('quantity')
        ->where('quantity', '!=', '')
        ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('stock_movements')->whereNotNull('quantity')->where('quantity', '!=', '')
            ->whereRaw("`quantity` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('quantity');
        echo "NON-NUMERIC in stock_movements.quantity: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('stock_movements')->where('quantity', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in stock_movements.quantity: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking stock_movements.quantity: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('store_settings')
        ->whereNotNull('low_stock_threshold')
        ->where('low_stock_threshold', '!=', '')
        ->whereRaw("`low_stock_threshold` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('store_settings')->whereNotNull('low_stock_threshold')->where('low_stock_threshold', '!=', '')
            ->whereRaw("`low_stock_threshold` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('low_stock_threshold');
        echo "NON-NUMERIC in store_settings.low_stock_threshold: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('store_settings')->where('low_stock_threshold', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in store_settings.low_stock_threshold: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking store_settings.low_stock_threshold: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('supplier_purchase_balances')
        ->whereNotNull('purchase_total')
        ->where('purchase_total', '!=', '')
        ->whereRaw("`purchase_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('supplier_purchase_balances')->whereNotNull('purchase_total')->where('purchase_total', '!=', '')
            ->whereRaw("`purchase_total` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('purchase_total');
        echo "NON-NUMERIC in supplier_purchase_balances.purchase_total: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('supplier_purchase_balances')->where('purchase_total', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in supplier_purchase_balances.purchase_total: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking supplier_purchase_balances.purchase_total: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('supplier_purchase_balances')
        ->whereNotNull('paid_amount')
        ->where('paid_amount', '!=', '')
        ->whereRaw("`paid_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('supplier_purchase_balances')->whereNotNull('paid_amount')->where('paid_amount', '!=', '')
            ->whereRaw("`paid_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('paid_amount');
        echo "NON-NUMERIC in supplier_purchase_balances.paid_amount: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('supplier_purchase_balances')->where('paid_amount', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in supplier_purchase_balances.paid_amount: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking supplier_purchase_balances.paid_amount: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('supplier_purchase_balances')
        ->whereNotNull('outstanding_amount')
        ->where('outstanding_amount', '!=', '')
        ->whereRaw("`outstanding_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('supplier_purchase_balances')->whereNotNull('outstanding_amount')->where('outstanding_amount', '!=', '')
            ->whereRaw("`outstanding_amount` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('outstanding_amount');
        echo "NON-NUMERIC in supplier_purchase_balances.outstanding_amount: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('supplier_purchase_balances')->where('outstanding_amount', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in supplier_purchase_balances.outstanding_amount: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking supplier_purchase_balances.outstanding_amount: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('transactions')
        ->whereNotNull('edit_count')
        ->where('edit_count', '!=', '')
        ->whereRaw("`edit_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('transactions')->whereNotNull('edit_count')->where('edit_count', '!=', '')
            ->whereRaw("`edit_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('edit_count');
        echo "NON-NUMERIC in transactions.edit_count: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('transactions')->where('edit_count', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in transactions.edit_count: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking transactions.edit_count: " . $e->getMessage() . "\n";
}

try {
    $bad = DB::table('welcome_emails')
        ->whereNotNull('sent_count')
        ->where('sent_count', '!=', '')
        ->whereRaw("`sent_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
        ->count();
    if ($bad > 0) {
        $sample = DB::table('welcome_emails')->whereNotNull('sent_count')->where('sent_count', '!=', '')
            ->whereRaw("`sent_count` NOT REGEXP '^-?[0-9]+(\\.[0-9]+)?$'")
            ->limit(3)->pluck('sent_count');
        echo "NON-NUMERIC in welcome_emails.sent_count: {$bad} rows, sample: " . json_encode($sample) . "\n";
    }
    $empty = DB::table('welcome_emails')->where('sent_count', '')->count();
    if ($empty > 0) {
        echo "EMPTY-STRING in welcome_emails.sent_count: {$empty} rows\n";
    }
} catch (\Throwable $e) {
    echo "ERROR checking welcome_emails.sent_count: " . $e->getMessage() . "\n";
}

echo "\nDone. Any table.column not listed above had no non-numeric/empty values.\n";
