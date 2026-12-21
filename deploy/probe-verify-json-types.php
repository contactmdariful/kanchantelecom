<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\PersonalLedgerTransaction;
use App\Models\SaleItem;

echo "=== PersonalLedgerTransaction (the exact model behind the user's reported bug) ===\n";
$t = PersonalLedgerTransaction::first();
if ($t) {
    $arr = $t->toArray();
    echo "amount raw value: " . var_export($arr['amount'], true) . "\n";
    echo "amount json: " . json_encode(['amount' => $arr['amount']]) . "\n";
    echo "is JSON number (not quoted)? " . (strpos(json_encode(['amount' => $arr['amount']]), '"amount":"') === false ? "YES" : "NO") . "\n";
} else {
    echo "(no rows)\n";
}

echo "\n=== SaleItem (quantity now integer-cast after the schema fix) ===\n";
$si = SaleItem::first();
if ($si) {
    $arr = $si->toArray();
    foreach (['quantity', 'unit_cost', 'total_cost', 'gross_amount', 'net_amount', 'profit_amount'] as $f) {
        echo "$f: " . var_export($arr[$f] ?? null, true) . " (php type: " . gettype($arr[$f] ?? null) . ")\n";
    }
}
