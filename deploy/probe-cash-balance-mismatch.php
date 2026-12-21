<?php
// Diagnostic probe v2: find WHY opening==closing(today) != realtime balance
// for the single real "cash" account. Hypothesis: one or more active
// transactions on this account have a `date` strictly AFTER today (BD),
// so they are excluded from both "opening as of today" (date < today) and
// "today's cash in/out" (dateFrom<=date<=dateTo=today), yet ARE included
// in accounts.current_balance (which sums ALL active transactions
// regardless of date). Read-only. Delete after use.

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
out('today', $today);

$accounts = Account::withoutShopScope()->where('account_type', 'cash')->get();

foreach ($accounts as $acc) {
    out('account', ['id' => $acc->id, 'name' => $acc->name, 'current_balance' => (float) $acc->current_balance, 'opening_balance' => (float) $acc->opening_balance]);

    // Future-dated active transactions (date > today)
    $future = Transaction::withoutShopScope()->where('account_id', $acc->id)
        ->where('status', 'active')
        ->where('date', '>', $today)
        ->orderBy('date')
        ->get(['id', 'type', 'amount', 'date', 'created_at', 'reference_type', 'reference_id', 'description']);
    out('future_dated_count', $future->count());
    out('future_dated_sum_signed', round($future->sum(fn ($t) => $t->type === 'credit' ? (float) $t->amount : -(float) $t->amount), 2));
    out('future_dated_rows', $future->toArray());

    // Sum of active transactions with date < today (used for opening-as-of-today)
    $beforeToday = Transaction::withoutShopScope()->where('account_id', $acc->id)
        ->where('status', 'active')->where('date', '<', $today)
        ->get()->sum(fn ($t) => $t->type === 'credit' ? (float) $t->amount : -(float) $t->amount);
    out('sum_before_today', round((float) $beforeToday, 2));

    // Sum of active transactions with date == today
    $onToday = Transaction::withoutShopScope()->where('account_id', $acc->id)
        ->where('status', 'active')->where('date', '=', $today)
        ->get()->sum(fn ($t) => $t->type === 'credit' ? (float) $t->amount : -(float) $t->amount);
    out('sum_on_today', round((float) $onToday, 2));

    out('reconstructed_opening_as_of_today', round((float) $acc->opening_balance + (float) $beforeToday, 2));
    out('reconstructed_realtime (opening+before+on+future)', round((float) $acc->opening_balance + (float) $beforeToday + (float) $onToday + (float) $future->sum(fn ($t) => $t->type === 'credit' ? (float) $t->amount : -(float) $t->amount), 2));
}

echo "out: DONE\n";
