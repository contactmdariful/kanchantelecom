<?php
// Diagnostic probe v3: confirmed the real cash account has active
// transactions dated today netting -37,680 (cash out), but the frontend's
// shop-scoped transactions query shows zero for today. Hypothesis: these
// specific transactions' own shop_id doesn't match the account's shop_id
// (or the caller's active shop), so the Eloquent shop-scope (BelongsToShop)
// silently excludes them from the frontend's direct supabase.from()
// query/QueryExecutor path, while the real-time balance derivation
// (SyncsAccountBalance/DerivesAccountBalance) recomputes by account_id only
// and is unaffected by shop scope. Read-only. Delete after use.

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Account;
use App\Models\Transaction;

function out($label, $v) {
    echo "out: {$label} = ".json_encode($v)."\n";
}

$today = \App\Services\BdDate::today();
$acc = Account::withoutShopScope()->where('account_type', 'cash')->first();
out('account_id', $acc->id);
out('account_shop_id', $acc->shop_id);

$todays = Transaction::withoutShopScope()->where('account_id', $acc->id)
    ->where('status', 'active')->where('date', $today)
    ->get(['id', 'shop_id', 'type', 'amount', 'date', 'created_at', 'edited_at', 'reference_type', 'reference_id', 'description', 'created_by']);

out('todays_active_tx_count', $todays->count());
foreach ($todays as $t) {
    out('todays_tx', [
        'id' => $t->id,
        'shop_id' => $t->shop_id,
        'shop_id_matches_account' => $t->shop_id === $acc->shop_id,
        'type' => $t->type,
        'amount' => (float) $t->amount,
        'date' => (string) $t->date,
        'created_at' => (string) $t->created_at,
        'edited_at' => (string) $t->edited_at,
        'reference_type' => $t->reference_type,
        'reference_id' => $t->reference_id,
        'description' => $t->description,
        'created_by' => $t->created_by,
    ]);
}

// Also check: does the SHOP-SCOPED query (simulating a real authenticated
// request for the account's own shop) find these rows?
$user = \App\Models\User::where('id', '!=', null)->whereHas('shopRoles', function ($q) use ($acc) {
    $q->where('shop_id', $acc->shop_id);
})->first();
if ($user) {
    \Illuminate\Support\Facades\Auth::setUser($user);
    \App\Services\Authz::setActiveShop($user->id, $acc->shop_id) ?? null;
    out('probe_user_id', $user->id);
    try {
        $scopedCount = Transaction::where('account_id', $acc->id)->where('status', 'active')->where('date', $today)->count();
        out('shop_scoped_todays_count_as_real_user', $scopedCount);
    } catch (\Throwable $e) {
        out('shop_scoped_query_error', $e->getMessage());
    }
} else {
    out('no_user_found_for_shop', true);
}

echo "out: DONE\n";
