<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

function out($k, $v) { echo "out: $k = " . json_encode($v) . "\n"; }

$ur = DB::table('user_shop_roles')->where('status', 'active')->first();
$user = \App\Models\User::find($ur->user_id);
Auth::setUser($user);

$account = Account::withoutShopScope()->where('shop_id', $ur->shop_id)->first();
if (!$account) { out('error', 'no account found for this shop'); echo "DONE\n"; exit; }

DB::beginTransaction();
try {
    $before = (float) $account->refresh()->current_balance;
    out('balance_before', $before);

    // Simulate exactly what usePayInstallment does: insert a transaction
    // (fires SyncsAccountBalance -> correct recompute), THEN call the
    // (now-fixed) update_account_balance RPC with the same delta.
    $amount = 500.0;
    Transaction::create([
        'shop_id' => $account->shop_id,
        'account_id' => $account->id,
        'type' => 'credit',
        'amount' => $amount,
        'reference_type' => 'installment_payment',
        'reference_id' => (string) \Illuminate\Support\Str::uuid(),
        'description' => 'TEST probe - installment payment double-count check',
        'date' => \App\Services\BdDate::today(),
        'created_by' => $user->id,
    ]);

    $afterTxOnly = (float) $account->refresh()->current_balance;
    out('balance_after_transaction_insert', $afterTxOnly);
    out('delta_from_transaction_alone', round($afterTxOnly - $before, 2));

    $result = app(\App\Services\Finance\UpdateAccountBalanceService::class)->run($user->id, $account->id, $amount);
    out('update_account_balance_rpc_result', $result);

    $afterRpcToo = (float) $account->refresh()->current_balance;
    out('balance_after_rpc_call_too', $afterRpcToo);
    out('total_delta_vs_before', round($afterRpcToo - $before, 2));
    out('expected_delta_no_double_count', $amount);
} finally {
    DB::rollBack();
    out('rolled_back', true);
}

echo "DONE\n";
