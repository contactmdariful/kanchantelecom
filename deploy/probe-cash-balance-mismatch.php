<?php
// Diagnostic probe: investigate why a single account's (e.g. "Cash")
// Opening/Closing (period-summary) balance disagrees with its real-time
// current_balance, as reported by the client via screenshot on 2026-12-21.
// Read-only. Delete after use.

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Account;
use App\Models\DailyClosing;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

function out($label, $v) {
    echo "out: {$label} = ".json_encode($v)."\n";
}

$today = \App\Services\BdDate::today();
out('today', $today);

// Find every "cash" type account across all shops, show its current_balance
// vs opening_balance vs a from-scratch transaction-sum reconstruction.
$accounts = Account::withoutShopScope()->where('account_type', 'cash')->get();
out('cash_account_count', $accounts->count());

foreach ($accounts as $acc) {
    $reconstructed = (float) ($acc->opening_balance ?? 0) + (float) Transaction::withoutShopScope()
        ->where('account_id', $acc->id)
        ->where('status', 'active')
        ->get()
        ->sum(fn ($t) => $t->type === 'credit' ? (float) $t->amount : -(float) $t->amount);

    $diff = round($reconstructed - (float) $acc->current_balance, 2);

    if (abs($diff) > 0.01) {
        out('MISMATCH_account', [
            'id' => $acc->id,
            'shop_id' => $acc->shop_id,
            'name' => $acc->name,
            'opening_balance' => (float) $acc->opening_balance,
            'current_balance' => (float) $acc->current_balance,
            'reconstructed_from_transactions' => round($reconstructed, 2),
            'diff' => $diff,
        ]);

        // Check for any daily_closings rows for this account (could explain
        // a stale opening-balance snapshot feeding inlineOpeningBalance()).
        $closings = DailyClosing::withoutShopScope()->where('account_id', $acc->id)
            ->orderByDesc('date')->get(['id', 'date', 'closing_balance', 'locked_at']);
        out('  closings_for_this_account', $closings->toArray());

        // Check transaction status breakdown (are there non-active ones that
        // should still count, e.g. 'voided' without a reversing entry?)
        $statusBreakdown = Transaction::withoutShopScope()->where('account_id', $acc->id)
            ->select('status', DB::raw('count(*) as cnt'), DB::raw('sum(amount) as total'))
            ->groupBy('status')->get();
        out('  status_breakdown', $statusBreakdown->toArray());

        // Check transaction type breakdown beyond credit/debit (any other type value?)
        $typeBreakdown = Transaction::withoutShopScope()->where('account_id', $acc->id)
            ->select('type', DB::raw('count(*) as cnt'))
            ->groupBy('type')->get();
        out('  type_breakdown', $typeBreakdown->toArray());

        // Date range / most recent transactions
        $recent = Transaction::withoutShopScope()->where('account_id', $acc->id)
            ->orderByDesc('created_at')->limit(5)
            ->get(['id', 'type', 'amount', 'status', 'date', 'created_at', 'updated_at', 'source_type', 'source_id']);
        out('  recent_transactions', $recent->toArray());

        // Total count of transactions
        out('  total_transaction_count', Transaction::withoutShopScope()->where('account_id', $acc->id)->count());

        // Check soft-deletes if model uses them
        if (in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, class_uses_recursive(Transaction::class))) {
            $trashedCount = Transaction::withoutShopScope()->where('account_id', $acc->id)->onlyTrashed()->count();
            out('  trashed_transaction_count', $trashedCount);
        } else {
            out('  transaction_model_uses_soft_deletes', false);
        }
    }
}

echo "out: DONE\n";
