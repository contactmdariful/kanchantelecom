<?php
// Diagnostic probe: investigate root cause(s) of the 252 products where
// inventory_ledger running balance disagrees with physical stock_items
// in_stock count (surfaced by the newly-wired audit_ledger_vs_physical
// RPC). Read-only. Delete after use.

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Services\Audit\LedgerVsPhysicalAuditService;
use Illuminate\Support\Facades\DB;

function out($label, $v) {
    echo "out: {$label} = ".json_encode($v)."\n";
}

$shopId = '149dd30f-aa74-4f15-96b9-5debde2a697c';

$svc = app(LedgerVsPhysicalAuditService::class);
// Run with a fake "authorized" check bypass by calling the raw query logic
// directly isn't available (private), so simulate a super-admin uid via a
// real user lookup instead.
$user = DB::table('users')->join('user_shop_roles', 'users.id', '=', 'user_shop_roles.user_id')
    ->where('user_shop_roles.shop_id', $shopId)->select('users.id')->first();
out('probe_user_id', $user->id ?? null);

$mismatches = $svc->run($user->id, $shopId);
out('mismatch_count', count($mismatches));

// Bucket by sign and rough magnitude
$ledgerHigher = 0; $physicalHigher = 0;
foreach ($mismatches as $m) {
    if ($m['ledger_balance'] > $m['physical_units']) $ledgerHigher++;
    else $physicalHigher++;
}
out('ledger_balance_higher_than_physical_count', $ledgerHigher);
out('physical_higher_than_ledger_count', $physicalHigher);

// Sample 5 products and trace their full history
$sample = array_slice($mismatches, 0, 5);
foreach ($sample as $m) {
    $pid = $m['product_id'];
    out('SAMPLE_product', $m);

    $ledgerRows = DB::table('inventory_ledger')->where('product_id', $pid)->where('shop_id', $shopId)
        ->orderBy('created_at')->get(['id', 'txn_type', 'reference_type', 'reference_id', 'quantity_in', 'quantity_out', 'running_balance', 'created_at', 'batch_id', 'serial_id']);
    out('  ledger_row_count', $ledgerRows->count());
    out('  ledger_txn_type_breakdown', $ledgerRows->groupBy('txn_type')->map->count());

    $stockStatusBreakdown = DB::table('stock_items')->where('product_id', $pid)->where('shop_id', $shopId)
        ->select('status', DB::raw('count(*) as cnt'))->groupBy('status')->get();
    out('  stock_items_status_breakdown', $stockStatusBreakdown->toArray());

    // Does this product track serials/IMEIs, or is it a simple quantity product?
    $product = DB::table('products')->where('id', $pid)->first(['id', 'name', 'track_type', 'tracking_mode', 'product_kind', 'track_stock']);
    out('  product_tracking_flags', $product);

    // Last 5 ledger rows for inspection
    out('  last_5_ledger_rows', $ledgerRows->slice(-5)->values()->toArray());

    // Hypothesis check: does the original system ever record sales in
    // inventory_ledger at all, or only in inventory_movements? If
    // inventory_movements' net (in - out) reconciles against physical
    // in_stock count, that confirms stock tracking itself is intact and
    // this is a pre-existing characteristic of inventory_ledger (which
    // never recorded sales by original design), not a data-integrity bug.
    $movIn = DB::table('inventory_movements')->where('product_id', $pid)->where('shop_id', $shopId)->where('type', 'in')->sum('quantity');
    $movOut = DB::table('inventory_movements')->where('product_id', $pid)->where('shop_id', $shopId)->where('type', 'out')->sum('quantity');
    out('  inventory_movements_net (in-out)', (float) $movIn - (float) $movOut);
    out('  inventory_movements_type_breakdown', DB::table('inventory_movements')->where('product_id', $pid)->where('shop_id', $shopId)
        ->select('type', 'reference_type', DB::raw('count(*) as cnt'), DB::raw('sum(quantity) as total_qty'))
        ->groupBy('type', 'reference_type')->get()->toArray());
}

echo "out: DONE\n";
