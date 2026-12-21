<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$total = DB::table('sales')->count();
$missing = DB::table('sales')->where(fn($q) => $q->whereNull('business_invoice_no')->orWhere('business_invoice_no', ''))->count();
echo "Total sales: $total\n";
echo "Missing business_invoice_no: $missing\n";

// Max numeric suffix among existing INV-### values
$maxRow = DB::selectOne("SELECT MAX(CAST(SUBSTRING(business_invoice_no, 5) AS UNSIGNED)) as max_n FROM sales WHERE business_invoice_no LIKE 'INV-%'");
echo "Max numeric suffix among existing INV-xxx values: " . ($maxRow->max_n ?? 'NULL') . "\n";

$invalidFormat = DB::table('sales')->whereNotNull('business_invoice_no')
    ->where('business_invoice_no', '!=', '')
    ->whereRaw("business_invoice_no NOT REGEXP '^INV-[0-9]{3,}$'")
    ->count();
echo "Non-NULL but wrong-format business_invoice_no: $invalidFormat\n";

$dupes = DB::table('sales')->select('business_invoice_no', DB::raw('COUNT(*) as c'))
    ->whereNotNull('business_invoice_no')->where('business_invoice_no', '!=', '')
    ->groupBy('business_invoice_no')->havingRaw('COUNT(*) > 1')->count();
echo "Distinct business_invoice_no values with duplicates: $dupes\n";

// When did it start going missing? earliest/latest sale with missing vs present
$firstMissing = DB::table('sales')->where(fn($q) => $q->whereNull('business_invoice_no')->orWhere('business_invoice_no', ''))->orderBy('created_at')->value('created_at');
$lastPresent = DB::table('sales')->whereNotNull('business_invoice_no')->where('business_invoice_no', '!=', '')->orderByDesc('created_at')->value('created_at');
echo "Earliest sale missing business_invoice_no (created_at): " . ($firstMissing ?? 'none') . "\n";
echo "Latest sale WITH business_invoice_no present (created_at): " . ($lastPresent ?? 'none') . "\n";

// Also check purchases invoice_no for similar issues, and the format of invoice_no used client-side for sales
$sampleInvoiceNo = DB::table('sales')->orderByDesc('created_at')->limit(5)->get(['id','invoice_no','business_invoice_no','created_at']);
foreach ($sampleInvoiceNo as $s) {
    echo "sale invoice_no={$s->invoice_no} business_invoice_no=" . ($s->business_invoice_no ?? 'NULL') . " created_at={$s->created_at}\n";
}
