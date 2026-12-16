<?php

namespace App\Services\Finance;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Transaction;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * void_expense(_expense_id, _reason). Voids the expense's ledger
 * transaction (DerivesAccountBalance recomputes the paying account the
 * instant its status flips, exactly as the original's comment notes for
 * its own trg_accounts_derive_balance trigger) and then deletes the
 * expense row outright -- not a soft-delete, matching the original's own
 * bare `DELETE FROM public.expenses WHERE id = _expense_id` exactly.
 */
class VoidExpenseService
{
    /**
     * @throws AuthorizationException  not authenticated / not a manager
     * @throws \RuntimeException       expense not found
     */
    public function run(?string $uid, string $expenseId, ?string $reason = null): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authorized');
        }

        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::isManager($uid)) {
            throw new AuthorizationException('Only managers can void expenses');
        }

        return DB::transaction(function () use ($uid, $shopId, $expenseId, $reason) {
            $expense = Expense::withoutShopScope()
                ->where('id', $expenseId)->where('shop_id', $shopId)
                ->lockForUpdate()->first();

            if (! $expense) {
                throw new \RuntimeException('Expense not found');
            }

            $details = [
                'category' => $expense->category,
                'amount' => (float) $expense->amount,
                'account_id' => $expense->account_id,
                'reason' => $reason,
            ];

            Transaction::where('reference_type', 'expense')
                ->where('reference_id', $expenseId)
                ->where('account_id', $expense->account_id)
                ->where('shop_id', $shopId)
                ->get()
                ->each(fn (Transaction $tx) => $tx->update([
                    'status' => 'voided',
                    'void_reason' => $reason ?? 'Expense voided',
                ]));

            $expense->delete();

            AuditLog::create([
                'shop_id' => $shopId,
                'user_id' => $uid,
                'action' => 'void',
                'entity_type' => 'expense',
                'entity_id' => $expenseId,
                'details' => $details,
            ]);

            return ['success' => true];
        });
    }
}
