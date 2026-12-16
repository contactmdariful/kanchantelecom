<?php

namespace App\Services\PersonalLedger;

use App\Models\PersonalLedgerTransaction;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * edit_personal_ledger_transaction(p_transaction_id, p_amount, p_account_id,
 * p_transaction_type, p_payment_method, p_purpose, p_notes, p_date).
 *
 * Literally "void the old one, create a new one carrying forward
 * whatever fields weren't overridden" -- exactly what the original does
 * (PERFORM void_personal_ledger_transaction(...) then RETURN
 * create_personal_ledger_transaction(...)), not a true in-place edit.
 * No separate permission check here: the original has none of its own
 * either, relying entirely on void_personal_ledger_transaction's own
 * admin-or-super gate (create_personal_ledger_transaction's own
 * has_any_role gate is looser and would pass for the same caller, so
 * void's gate is the one that actually matters).
 */
class EditPersonalLedgerTransactionService
{
    public function __construct(
        private VoidPersonalLedgerTransactionService $void,
        private CreatePersonalLedgerTransactionService $create,
    ) {}

    /**
     * @throws \Illuminate\Auth\Access\AuthorizationException  not admin-or-super (from the void step)
     * @throws \RuntimeException  transaction not found / already voided / validation errors from the create step
     */
    public function run(?string $uid, string $shopId, string $transactionId, array $payload): array
    {
        return DB::transaction(function () use ($uid, $shopId, $transactionId, $payload) {
            $tx = PersonalLedgerTransaction::withoutShopScope()->where('id', $transactionId)->first();

            if (! $tx) {
                throw new \RuntimeException('Transaction not found');
            }
            if ($tx->status !== 'active') {
                throw new \RuntimeException('Transaction is already voided');
            }

            $this->void->run($uid, $shopId, $transactionId, 'Edited / replaced', $uid);

            return $this->create->run($uid, $shopId, [
                'person_id' => $tx->person_id,
                'transaction_type' => $payload['transaction_type'] ?? $tx->transaction_type,
                'amount' => $payload['amount'] ?? $tx->amount,
                'account_id' => $payload['account_id'] ?? $tx->account_id,
                'payment_method' => $payload['payment_method'] ?? $tx->payment_method,
                'purpose' => $payload['purpose'] ?? $tx->purpose,
                'notes' => $payload['notes'] ?? $tx->notes,
                'date' => $payload['date'] ?? $tx->date,
                'created_by' => $uid,
            ]);
        });
    }
}
