<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

echo "=== Account status breakdown ===\n";
DB::table('accounts')->select('status', DB::raw('COUNT(*) as c'), DB::raw('SUM(current_balance) as total_balance'))
    ->groupBy('status')->get()->each(function ($r) {
        echo "status={$r->status} count={$r->c} total_current_balance={$r->total_balance}\n";
    });

echo "\n=== Per-shop: active-only balance vs all-accounts balance (today's mismatch simulation) ===\n";
$shops = DB::table('accounts')->select('shop_id')->distinct()->pluck('shop_id');
foreach ($shops as $shopId) {
    $activeBal = DB::table('accounts')->where('shop_id', $shopId)->where('status', 'active')->sum('current_balance');
    $allBal = DB::table('accounts')->where('shop_id', $shopId)->sum('current_balance');
    $inactiveCount = DB::table('accounts')->where('shop_id', $shopId)->where('status', '!=', 'active')->count();
    if ($inactiveCount > 0) {
        echo "shop={$shopId} active_accounts_balance={$activeBal} all_accounts_balance={$allBal} inactive_account_count={$inactiveCount} diff=" . ($allBal - $activeBal) . "\n";
    }
}

echo "\n=== Direct test: AccountPeriodSummaryService vs active-only current_balance sum, for a real shop today ===\n";
$shopId = DB::table('accounts')->where('status', 'active')->value('shop_id');
if ($shopId) {
    $today = \App\Services\BdDate::today();
    $svc = app(\App\Services\Reports\AccountPeriodSummaryService::class);
    // Find a real user in this shop to pass as callerId (service uses Authz::currentShopId($callerId))
    $uid = DB::table('user_active_shop')->where('shop_id', $shopId)->value('user_id');
    if (!$uid) {
        $uid = DB::table('user_shop_roles')->where('shop_id', $shopId)->value('user_id');
    }
    $result = $svc->run($uid, null, $today, $today);
    echo "AccountPeriodSummaryService (today, all accounts): " . json_encode($result) . "\n";
    $activeOnlyBal = DB::table('accounts')->where('shop_id', $shopId)->where('status', 'active')->sum('current_balance');
    echo "Real-time sum of ACTIVE accounts only: $activeOnlyBal\n";
    echo "Difference (closing_balance - active_only_realtime): " . ($result['closing_balance'] - $activeOnlyBal) . "\n";
}
