<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Expense;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * post_expense(_category, _amount, _date, _account_id, _note). Records
 * an expense row and posts a matching debit transaction against the
 * paying account in one step.
 */
class PostExpenseService
{
    /**
     * @throws AuthorizationException  not authenticated / not a shop member / cross-shop account
     * @throws \RuntimeException       bad amount / account not found
     */
    public function run(?string $uid, array $payload): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authorized');
        }

        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::hasAnyRole($uid, $shopId)) {
            throw new AuthorizationException('Not authorized');
        }

        $category = (string) ($payload['category'] ?? '');
        $amount = (float) ($payload['amount'] ?? 0);
        $date = $payload['date'] ?? BdDate::today();
        $accountId = (string) ($payload['account_id'] ?? '');
        $note = isset($payload['note']) ? trim((string) $payload['note']) : null;
        $note = ($note === '') ? null : $note;

        if ($amount <= 0) {
            throw new \RuntimeException('Expense amount must be greater than zero');
        }

        return DB::transaction(function () use ($uid, $shopId, $category, $amount, $date, $accountId, $note) {
            $account = Account::withoutShopScope()->where('id', $accountId)->lockForUpdate()->first();

            if (! $account) {
                throw new \RuntimeException('Account not found');
            }
            if ($account->shop_id !== $shopId) {
                throw new AuthorizationException('Account belongs to a different shop');
            }

            $expense = Expense::withoutShopScope()->create([
                'shop_id' => $shopId,
                'category' => $category,
                'amount' => $amount,
                'date' => $date,
                'note' => $note,
                'account_id' => $accountId,
                'created_by' => $uid,
            ]);

            Transaction::create([
                'shop_id' => $shopId,
                'account_id' => $accountId,
                'type' => 'debit',
                'amount' => $amount,
                'reference_type' => 'expense',
                'reference_id' => $expense->id,
                'description' => "Expense: {$category}",
                'date' => $date,
                'created_by' => $uid,
            ]);

            return ['expense_id' => $expense->id];
        });
    }
}
