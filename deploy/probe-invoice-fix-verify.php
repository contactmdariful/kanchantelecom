<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Models\BusinessInvoiceCounter;
use App\Services\Sales\BusinessInvoiceNumberService;

echo "=== Post-migration state ===\n";
$total = DB::table('sales')->count();
$missing = DB::table('sales')->where(fn($q) => $q->whereNull('business_invoice_no')->orWhere('business_invoice_no', ''))->count();
echo "Total sales: $total\n";
echo "Missing business_invoice_no: $missing (expect 0)\n";

$dupes = DB::table('sales')
    ->select('business_invoice_no', DB::raw('COUNT(*) as c'))
    ->whereNotNull('business_invoice_no')
    ->groupBy('business_invoice_no')
    ->having('c', '>', 1)
    ->get();
echo "Duplicate business_invoice_no values: " . $dupes->count() . " (expect 0)\n";

$badFormat = DB::table('sales')
    ->whereNotNull('business_invoice_no')
    ->where('business_invoice_no', 'not like', 'INV-%')
    ->count();
echo "Non-NULL but wrong-format: $badFormat (expect 0)\n";

$maxN = DB::selectOne("SELECT MAX(CAST(SUBSTRING(business_invoice_no, 5) AS UNSIGNED)) as max_n FROM sales WHERE business_invoice_no LIKE 'INV-%'");
echo "Max numeric suffix now: " . ($maxN->max_n ?? 'NULL') . " (expect 3113)\n";

$counter = BusinessInvoiceCounter::find(1);
echo "Counter row: " . ($counter ? "id=1 next_seq={$counter->next_seq}" : "MISSING") . " (expect next_seq=3114)\n";

echo "\n=== Sample of backfilled rows ===\n";
DB::table('sales')->orderByDesc('created_at')->limit(3)->get(['id','invoice_no','business_invoice_no','created_at'])
  ->each(fn($r) => print("id={$r->id} invoice_no={$r->invoice_no} business_invoice_no={$r->business_invoice_no} created_at={$r->created_at}\n"));

echo "\n=== Live round-trip test of BusinessInvoiceNumberService (inside rolled-back transaction) ===\n";
DB::beginTransaction();
try {
    $svc = app(BusinessInvoiceNumberService::class);
    $first = $svc->next();
    $second = $svc->next();
    echo "First call: $first (expect INV-3114)\n";
    echo "Second call: $second (expect INV-3115)\n";
    $counterNow = DB::table('business_invoice_counters')->where('id', 1)->value('next_seq');
    echo "Counter after 2 calls (inside txn): $counterNow (expect 3116)\n";
} finally {
    DB::rollBack();
}
$counterAfterRollback = BusinessInvoiceCounter::find(1)->next_seq;
echo "Counter after rollback: $counterAfterRollback (expect still 3114, confirming rollback worked / no side effect)\n";

echo "\n=== Simulate real Sale::create() path (shop_id/user from real data, rolled back) ===\n";
$lastSale = DB::table('sales')->orderByDesc('created_at')->first(['shop_id', 'customer_id', 'created_by']);
DB::beginTransaction();
try {
    $sale = \App\Models\Sale::create([
        'shop_id' => $lastSale->shop_id,
        'customer_id' => $lastSale->customer_id,
        'invoice_no' => 'POS-TEMP-PROBE-TEST',
        'date' => \App\Services\BdDate::today(),
        'sale_type' => 'retail',
        'status' => 'confirmed',
        'subtotal' => 0,
        'discount_amount' => 0,
        'total_amount' => 0,
        'paid_amount' => 0,
        'due_amount' => 0,
        'notes' => 'probe test (rolled back)',
        'created_by' => $lastSale->created_by,
        'customer_paid' => 0,
        'change_amount' => 0,
    ]);
    echo "Created test Sale id={$sale->id}\n";
    echo "Auto-assigned business_invoice_no: {$sale->business_invoice_no} (expect INV-3114, via trait firing on creation)\n";
} catch (\Throwable $e) {
    echo "ERROR creating test sale: " . $e->getMessage() . "\n";
} finally {
    DB::rollBack();
}
$counterFinal = BusinessInvoiceCounter::find(1)->next_seq;
echo "Counter after this rolled-back test: $counterFinal (expect still 3114)\n";
