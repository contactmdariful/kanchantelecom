<?php

namespace App\Services\Finance;

use App\Models\AuditLog;
use App\Models\Transaction;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * void_cash_transaction(p_transaction_id uuid, p_reason text). Voids a
 * manual Cash In / Cash Out entry (or, for a linked transfer, BOTH legs
 * sharing its reference_id/reference_type) -- deliberately restricted to
 * only the three reference_types post_cash_transaction itself posts
 * ('manual', 'cash_in_linked', 'cash_out_linked'), so this can't be used
 * as a backdoor to void a sale/purchase/return transaction that has its
 * own dedicated void path with its own side effects.
 *
 * The original does a manual `UPDATE accounts SET current_balance = ...`
 * per leg immediately before voiding it; omitted here as redundant --
 * SyncsAccountBalance/DerivesAccountBalance recompute the account from
 * the ledger the instant each leg's status flips to 'voided' (same
 * reasoning as cancel_purchase/edit_purchase; see the account-balance
 * section of this file).
 */
class VoidCashTransactionService
{
    /**
     * @throws AuthorizationException  not authenticated / not a shop member / cross-shop
     * @throws \RuntimeException       missing reason / not found / already voided / wrong reference_type
     */
    public function run(?string $uid, string $transactionId, string $reason): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authorized');
        }

        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::hasAnyRole($uid, $shopId)) {
            throw new AuthorizationException('Not authorized');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new \RuntimeException('Reason is required');
        }

        return DB::transaction(function () use ($uid, $shopId, $transactionId, $reason) {
            $tx = Transaction::withoutShopScope()->where('id', $transactionId)->lockForUpdate()->first();

            if (! $tx) {
                throw new \RuntimeException('Transaction not found');
            }
            if ($tx->shop_id !== $shopId && ! Authz::isSuperAdmin($uid)) {
                throw new AuthorizationException('Transaction belongs to a different shop');
            }
            if ($tx->status !== 'active') {
                throw new \RuntimeException('Transaction is already voided');
            }

            $refType = $tx->reference_type ?? 'manual';
            if (! in_array($refType, ['manual', 'cash_in_linked', 'cash_out_linked'], true)) {
                throw new \RuntimeException(
                    "Only manual and linked Cash In / Cash Out entries can be voided here. Correct {$refType} entries from their own module."
                );
            }

            $legsQuery = Transaction::withoutShopScope()->where('status', 'active')
                ->where(function ($q) use ($tx, $transactionId) {
                    $q->where('id', $transactionId);
                    if ($tx->reference_id !== null) {
                        $q->orWhere(function ($q2) use ($tx) {
                            $q2->where('reference_id', $tx->reference_id)
                                ->where('reference_type', $tx->reference_type);
                        });
                    }
                })
                ->orderBy('id')
                ->lockForUpdate();

            $legs = $legsQuery->get();
            $count = 0;

            foreach ($legs as $leg) {
                $leg->update([
                    'status' => 'voided',
                    'void_reason' => $reason,
                    'voided_by' => $uid,
                    'voided_at' => now(),
                ]);
                $count++;
            }

            AuditLog::create([
                'shop_id' => $tx->shop_id,
                'user_id' => $uid,
                'action' => 'void_transaction',
                'entity_type' => 'transaction',
                'entity_id' => $transactionId,
                'details' => [
                    'amount' => (float) $tx->amount,
                    'type' => $tx->type,
                    'reference_type' => $tx->reference_type,
                    'legs_voided' => $count,
                    'reason' => $reason,
                ],
            ]);

            return ['voided_legs' => $count];
        });
    }
}
