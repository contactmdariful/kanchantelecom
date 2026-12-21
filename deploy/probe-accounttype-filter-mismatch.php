<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$shopId = DB::table('accounts')->where('status', 'active')->value('shop_id');
echo "=== Account types for shop $shopId ===\n";
DB::table('accounts')->where('shop_id', $shopId)->where('status', 'active')
    ->select('account_type', DB::raw('COUNT(*) as c'), DB::raw('SUM(current_balance) as bal'))
    ->groupBy('account_type')->get()->each(function ($r) {
        echo "type={$r->account_type} count={$r->c} balance={$r->bal}\n";
    });

$today = \App\Services\BdDate::today();
$uid = DB::table('user_active_shop')->where('shop_id', $shopId)->value('user_id')
    ?? DB::table('user_shop_roles')->where('shop_id', $shopId)->value('user_id');

$svc = app(\App\Services\Reports\AccountPeriodSummaryService::class);
$result = $svc->run($uid, null, $today, $today);
echo "\nAccountPeriodSummaryService (no account_id, no type filter, today): " . json_encode($result) . "\n";

echo "\n=== Simulated frontend 'totalBalance' if an account_type filter were applied (no accountId) ===\n";
$types = DB::table('accounts')->where('shop_id', $shopId)->where('status', 'active')->distinct()->pluck('account_type');
foreach ($types as $t) {
    $filteredBal = DB::table('accounts')->where('shop_id', $shopId)->where('status', 'active')->where('account_type', $t)->sum('current_balance');
    echo "account_type=$t -> totalBalance(filtered)=$filteredBal vs closing_balance(unfiltered RPC)={$result['closing_balance']} diff=" . ($result['closing_balance'] - $filteredBal) . "\n";
}
