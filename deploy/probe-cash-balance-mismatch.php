<?php
// Diagnostic probe v4: confirm the hypothesis that Transaction's `date`
// cast ('date', not 'date:Y-m-d') serializes to JSON as a datetime string
// ("2026-12-21 00:00:00" or similar) rather than a bare date ("2026-12-21"),
// and that this breaks client-side string comparisons against a plain
// "YYYY-MM-DD" filter value (e.g. src/pages/AccountStatement.tsx's
// filteredTx: `if (dateTo && d > dateTo) return false;` where d is this
// serialized date string) -- causing every transaction on the exact
// selected end-date to be silently excluded from the client-side
// recomputation, while the backend-filtered raw list and the account's
// real-time balance are both unaffected and correct. Read-only.

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Account;
use App\Models\Transaction;
use App\Services\Db\QueryExecutor;

function out($label, $v) {
    echo "out: {$label} = ".json_encode($v)."\n";
}

$today = \App\Services\BdDate::today();
$acc = Account::withoutShopScope()->where('account_type', 'cash')->first();

$tx = Transaction::withoutShopScope()->where('account_id', $acc->id)
    ->where('status', 'active')->where('date', $today)->first();

out('raw_php_date_cast_value', (string) $tx->date);
out('model_toArray_date_field', $tx->toArray()['date']);
out('model_toJson_date_field_raw', $tx->toJson());

// Simulate the exact same path the frontend's supabase.from('transactions')
// select(*) call takes: QueryExecutor::run() -> rowsToArray().
$executor = app(QueryExecutor::class);
$result = $executor->run([
    'table' => 'transactions',
    'action' => 'select',
    'select' => '*',
    'filters' => [
        ['col' => 'account_id', 'op' => 'eq', 'value' => $acc->id],
        ['col' => 'status', 'op' => 'eq', 'value' => 'active'],
        ['col' => 'date', 'op' => 'gte', 'value' => $today],
        ['col' => 'date', 'op' => 'lte', 'value' => $today],
    ],
]);
$rows = $result['data'] ?? $result;
out('QueryExecutor_rows_returned_for_today', is_array($rows) ? count($rows) : 'NOT_ARRAY');
if (is_array($rows) && count($rows) > 0) {
    out('QueryExecutor_first_row_date_field', $rows[0]['date'] ?? null);
    // This is EXACTLY what the frontend receives as `tx.date` and compares
    // via plain JS string `>`/`<` against the "YYYY-MM-DD" input value.
    $dateFieldAsReturned = (string) ($rows[0]['date'] ?? '');
    out('string_comparison_d_gt_dateTo', $dateFieldAsReturned > $today);
    out('string_comparison_would_exclude_this_row_from_filteredTx', $dateFieldAsReturned > $today);
}

echo "out: DONE\n";
