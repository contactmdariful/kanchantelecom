<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$shopId = DB::table('accounts')->where('status', 'active')->value('shop_id');
$uid = DB::table('user_active_shop')->where('shop_id', $shopId)->value('user_id')
    ?? DB::table('user_shop_roles')->where('shop_id', $shopId)->value('user_id');

$dispatcher = app(\App\Services\Db\RpcDispatcher::class);

echo "=== current_shop_id ===\n";
$r1 = $dispatcher->dispatch('current_shop_id', [], $uid);
echo json_encode($r1) . "\n";
echo "Matches real shop id? " . ($r1['data'] === $shopId ? "YES" : "NO -- BUG") . "\n";

echo "\n=== audit_ledger_vs_physical ===\n";
$r2 = $dispatcher->dispatch('audit_ledger_vs_physical', ['_shop_id' => $shopId], $uid);
echo "error: " . json_encode($r2['error']) . "\n";
echo "data count: " . count($r2['data'] ?? []) . "\n";
echo "sample: " . json_encode(array_slice($r2['data'] ?? [], 0, 3)) . "\n";

echo "\n=== audit_ledger_vs_physical: unauthorized caller returns empty, not error ===\n";
$r3 = $dispatcher->dispatch('audit_ledger_vs_physical', ['_shop_id' => $shopId], null);
echo json_encode($r3) . "\n";
