<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$maxRow = DB::selectOne("SELECT MAX(CAST(SUBSTRING(business_invoice_no, 5) AS UNSIGNED)) as max_n FROM sales WHERE business_invoice_no LIKE 'INV-%'");
$next = ((int) ($maxRow->max_n ?? 0)) + 1;
echo "Starting next value: $next\n";

$missing = DB::table('sales')
    ->where(fn ($q) => $q->whereNull('business_invoice_no')->orWhere('business_invoice_no', ''))
    ->orderBy('created_at')
    ->orderBy('id')
    ->get(['id', 'shop_id', 'created_at', 'invoice_no']);

echo "Rows to backfill: " . $missing->count() . "\n\n";
$n = $next;
foreach ($missing as $row) {
    $nStr = (string) $n;
    $formatted = 'INV-'.(strlen($nStr) < 3 ? str_pad($nStr, 3, '0', STR_PAD_LEFT) : $nStr);
    echo "sale {$row->id} (shop {$row->shop_id}, created {$row->created_at}, temp invoice_no {$row->invoice_no}) -> $formatted\n";
    $n++;
}
echo "\nFinal counter would be seeded to: $n\n";

// Sanity: confirm none of the new INV-xxx values would collide with an existing one.
$existing = DB::table('sales')->where('business_invoice_no', 'like', 'INV-%')->pluck('business_invoice_no')->all();
$collisions = 0;
$n = $next;
foreach ($missing as $row) {
    $nStr = (string) $n;
    $formatted = 'INV-'.(strlen($nStr) < 3 ? str_pad($nStr, 3, '0', STR_PAD_LEFT) : $nStr);
    if (in_array($formatted, $existing, true)) {
        $collisions++;
        echo "COLLISION: $formatted already exists!\n";
    }
    $n++;
}
echo "Collisions found: $collisions (expected 0)\n";
