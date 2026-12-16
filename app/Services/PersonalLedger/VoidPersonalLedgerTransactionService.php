<?php

namespace App\Services\PersonalLedger;

use App\Models\PersonalLedgerPerson;
use App\Models\PersonalLedgerTransaction;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * void_personal_ledger_transaction(p_transaction_id, p_reason, p_voided_by).
 * Shop Admin / Super Admin only. Reverses the person's running balance and
 * posts a reversing account transaction (reference_type='personal_ledger_void')
 * -- it does NOT touch the original account transaction at all (no
 * void_reason/status flip on it), exactly matching the original, which
 * only ever inserts a brand new reversing leg rather than voiding the
 * first one.
 */
class VoidPersonalLedgerTransactionService
{
    private const CREDIT_TYPES = ['deposit', 'hawlat_received'];
    private const DEBIT_TYPES = ['withdraw', 'expense', 'hawlat_given'];

    /**
     * @throws AuthorizationException  not admin-or-super / cross-shop
     * @throws \RuntimeException       missing reason / not found or already voided
     */
    public function run(?string $uid, string $shopId, string $transactionId, string $reason, ?string $voidedBy = null): array
    {
        if (! Authz::isAdminOrSuper($uid)) {
            throw new AuthorizationException('Only Shop Admin or Super Admin can void personal ledger transactions');
        }

        if (trim($reason) === '') {
            throw new \RuntimeException('Reason is required');
        }

        return DB::transaction(function () use ($uid, $shopId, $transactionId, $reason, $voidedBy) {
            $tx = PersonalLedgerTransaction::withoutShopScope()
                ->where('id', $transactionId)->where('status', 'active')
                ->lockForUpdate()->first();

            if (! $tx) {
                throw new \RuntimeException('Transaction not found or already voided');
            }
            if ($tx->shop_id !== $shopId && ! Authz::isSuperAdmin($uid)) {
                throw new AuthorizationException('Transaction belongs to a different shop');
            }

            if (in_array($tx->transaction_type, self::CREDIT_TYPES, true)) {
                $reverseDelta = -(float) $tx->amount;
                $reverseAcctType = 'debit';
            } elseif (in_array($tx->transaction_type, self::DEBIT_TYPES, true)) {
                $reverseDelta = (float) $tx->amount;
                $reverseAcctType = 'credit';
            } else { // adjustment
                $wasCredit = $tx->linked_transaction_id
                    && Transaction::where('id', $tx->linked_transaction_id)->where('type', 'credit')->exists();
                $reverseDelta = $wasCredit ? -(float) $tx->amount : (float) $tx->amount;
                $reverseAcctType = $wasCredit ? 'debit' : 'credit';
            }

            $tx->update([
                'status' => 'void',
                'void_reason' => $reason,
                'voided_by' => $voidedBy ?? $uid,
                'updated_at' => now(),
            ]);

            $person = PersonalLedgerPerson::withoutShopScope()->where('id', $tx->person_id)->lockForUpdate()->first();
            $person->current_balance = (float) $person->current_balance + $reverseDelta;
            $person->updated_at = now();
            $person->save();
            $newBalance = (float) $person->current_balance;

            $reverseTx = Transaction::create([
                'shop_id' => $shopId,
                'account_id' => $tx->account_id,
                'type' => $reverseAcctType,
                'amount' => $tx->amount,
                'reference_type' => 'personal_ledger_void',
                'reference_id' => $transactionId,
                'description' => "VOID: Amanat/Hawlat {$tx->transaction_type} - {$reason}",
                'date' => BdDate::today(),
                'created_by' => $uid,
            ]);

            return [
                'voided_transaction_id' => $transactionId,
                'reverse_transaction_id' => $reverseTx->id,
                'new_balance' => $newBalance,
            ];
        });
    }
}
