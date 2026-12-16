<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Transaction;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * update_expense(_expense_id, _category, _amount, _date, _account_id, _note).
 *
 * Two distinct paths, exactly as the original:
 *  - Same account: the existing active expense transaction is updated
 *    in place (amount/date/description/note).
 *  - Different account: the old transaction is voided (status='voided',
 *    a fixed void_reason -- the original does not accept voided_by/
 *    voided_at here, so neither does this port) and a brand new
 *    transaction is posted on the new account.
 * Both go through model save()/create(), so SyncsAccountBalance/
 * DerivesAccountBalance recompute whichever account(s) are affected.
 */
class UpdateExpenseService
{
    /**
     * @throws AuthorizationException  not authenticated / not manager-or-accounts-staff / cross-shop account
     * @throws \RuntimeException       bad amount / expense not found
     */
    public function run(?string $uid, string $expenseId, array $payload): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authorized');
        }

        $shopId = Authz::assertActiveShop($uid);

        if (! (Authz::isManager($uid) || Authz::hasRole($uid, 'accounts_staff'))) {
            throw new AuthorizationException('Not authorized');
        }

        $category = (string) ($payload['category'] ?? '');
        $amount = (float) ($payload['amount'] ?? 0);
        $date = $payload['date'] ?? null;
        $accountId = (string) ($payload['account_id'] ?? '');
        $note = $payload['note'] ?? null;

        if ($amount <= 0) {
            throw new \RuntimeException('Amount must be greater than 0');
        }

        return DB::transaction(function () use ($uid, $shopId, $expenseId, $category, $amount, $date, $accountId, $note) {
            $expense = Expense::withoutShopScope()
                ->where('id', $expenseId)->where('shop_id', $shopId)
                ->lockForUpdate()->first();

            if (! $expense) {
                throw new \RuntimeException('Expense not found');
            }

            $oldSnapshot = [
                'category' => $expense->category,
                'amount' => (float) $expense->amount,
                'account_id' => $expense->account_id,
            ];

            if ($expense->account_id !== $accountId) {
                $newAccount = Account::withoutShopScope()->where('id', $accountId)->where('shop_id', $shopId)->first();

                if (! $newAccount) {
                    throw new \RuntimeException('Target account not found or access denied');
                }

                Transaction::where('reference_type', 'expense')
                    ->where('reference_id', $expenseId)
                    ->where('account_id', $oldSnapshot['account_id'])
                    ->get()
                    ->each(fn (Transaction $tx) => $tx->update([
                        'status' => 'voided',
                        'void_reason' => 'Account changed during expense edit',
                    ]));

                Transaction::create([
                    'shop_id' => $shopId,
                    'account_id' => $accountId,
                    'type' => 'debit',
                    'amount' => $amount,
                    'reference_type' => 'expense',
                    'reference_id' => $expenseId,
                    'description' => "Expense: {$category}",
                    'date' => $date,
                    'note' => $note,
                    'created_by' => $uid,
                ]);
            } else {
                Transaction::where('reference_type', 'expense')
                    ->where('reference_id', $expenseId)
                    ->where('account_id', $oldSnapshot['account_id'])
                    ->where('status', 'active')
                    ->get()
                    ->each(fn (Transaction $tx) => $tx->update([
                        'amount' => $amount,
                        'date' => $date,
                        'description' => "Expense: {$category}",
                        'note' => $note,
                    ]));
            }

            $expense->update([
                'category' => $category,
                'amount' => $amount,
                'date' => $date,
                'account_id' => $accountId,
                'note' => $note,
            ]);

            AuditLog::create([
                'shop_id' => $shopId,
                'user_id' => $uid,
                'action' => 'update',
                'entity_type' => 'expense',
                'entity_id' => $expenseId,
                'details' => [
                    'old' => $oldSnapshot,
                    'new' => [
                        'category' => $category,
                        'amount' => $amount,
                        'account_id' => $accountId,
                    ],
                ],
            ]);

            return ['success' => true];
        });
    }
}
