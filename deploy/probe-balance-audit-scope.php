<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

echo "=== Scope of CollectCustomerBulkDueService date-mismatch bug ===\n";
$rows = DB::table('transactions')
    ->where('reference_type', 'customer_bulk_payment')
    ->get(['id', 'date', 'created_at']);
echo "Total customer_bulk_payment transactions: " . $rows->count() . "\n";
$mismatch = 0;
foreach ($rows as $r) {
    $createdDhaka = \Illuminate\Support\Carbon::parse($r->created_at, 'UTC')->setTimezone('Asia/Dhaka')->toDateString();
    $storedDate = \Illuminate\Support\Carbon::parse($r->date)->toDateString();
    if ($createdDhaka !== $storedDate) {
        $mismatch++;
        echo "MISMATCH id={$r->id} stored_date={$storedDate} created_at(UTC)={$r->created_at} created_at(Dhaka date)={$createdDhaka}\n";
    }
}
echo "Mismatched rows: $mismatch\n";

echo "\n=== App timezone config ===\n";
echo "config('app.timezone') = " . config('app.timezone') . "\n";
echo "now()->toDateString() = " . now()->toDateString() . "\n";
echo "BdDate::today() = " . \App\Services\BdDate::today() . "\n";
echo "Server time now (UTC): " . \Illuminate\Support\Carbon::now('UTC')->toDateTimeString() . "\n";

echo "\n=== Current state of daily_closings / lock feature in MySQL ===\n";
$dc = DB::table('daily_closings')->count();
echo "daily_closings row count: $dc\n";

echo "\n=== Broader scan: any transactions.date far from created_at's Dhaka date (any reference_type) ===\n";
$all = DB::table('transactions')->select('id','date','created_at','reference_type')->orderByDesc('created_at')->limit(5000)->get();
$broadMismatch = 0;
$byType = [];
foreach ($all as $r) {
    $createdDhaka = \Illuminate\Support\Carbon::parse($r->created_at, 'UTC')->setTimezone('Asia/Dhaka')->toDateString();
    $storedDate = \Illuminate\Support\Carbon::parse($r->date)->toDateString();
    if ($createdDhaka !== $storedDate) {
        $broadMismatch++;
        $byType[$r->reference_type] = ($byType[$r->reference_type] ?? 0) + 1;
    }
}
echo "Scanned (most recent) " . $all->count() . " transactions; mismatched: $broadMismatch\n";
foreach ($byType as $type => $count) {
    echo "  $type: $count\n";
}
