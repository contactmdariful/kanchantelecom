<?php

namespace App\Services\PersonalLedger;

use App\Models\Account;
use App\Models\PersonalLedgerPerson;
use App\Models\PersonalLedgerTransaction;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * create_personal_ledger_transaction(p_person_id, p_transaction_type,
 * p_amount, p_account_id, p_payment_method, p_purpose, p_notes, p_date,
 * p_created_by). "Amanat/Hawlat" tracking -- informal deposits/
 * withdrawals/loans held on behalf of a person who is not a customer or
 * supplier, each one also posting a real account transaction.
 *
 * `personal_ledger_people.current_balance` is NOT ledger-derived (there
 * is no DerivesAccountBalance-equivalent trait for this table in
 * Postgres either -- it's a plain incremental `UPDATE ... SET
 * current_balance = current_balance + delta`), so this service updates
 * it the same way, directly. The *account*'s own balance, by contrast,
 * goes through the usual Transaction save() -> SyncsAccountBalance ->
 * DerivesAccountBalance recompute -- the original's final manual
 * `UPDATE accounts SET current_balance = current_balance + delta` is
 * omitted here as redundant, same reasoning as everywhere else in this
 * port.
 */
class CreatePersonalLedgerTransactionService
{
    private const CREDIT_TYPES = ['deposit', 'hawlat_received'];
    private const DEBIT_TYPES = ['withdraw', 'expense', 'hawlat_given'];

    /**
     * @throws AuthorizationException  not authorized / cross-shop person or account
     * @throws \RuntimeException       bad amount / missing purpose / not found
     */
    public function run(?string $uid, string $shopId, array $payload): array
    {
        if (! Authz::hasAnyRole($uid, $shopId)) {
            throw new AuthorizationException('Not authorized');
        }

        $personId = (string) ($payload['person_id'] ?? '');
        $type = (string) ($payload['transaction_type'] ?? '');
        $amount = (float) ($payload['amount'] ?? 0);
        $accountId = (string) ($payload['account_id'] ?? '');
        $paymentMethod = $payload['payment_method'] ?? null;
        $purpose = $payload['purpose'] ?? null;
        $notes = $payload['notes'] ?? null;
        $date = $payload['date'] ?? BdDate::today();
        $createdBy = $uid; // never taken from the browser

        if ($amount <= 0) {
            throw new \RuntimeException('Amount must be greater than 0');
        }
        if (in_array($type, ['expense', 'adjustment'], true) && (($purpose ?? '') === '')) {
            throw new \RuntimeException("Purpose/reason is required for {$type} transactions");
        }

        return DB::transaction(function () use (
            $uid, $shopId, $personId, $type, $amount, $accountId,
            $paymentMethod, $purpose, $notes, $date, $createdBy
        ) {
            $person = PersonalLedgerPerson::withoutShopScope()->where('id', $personId)->lockForUpdate()->first();

            if (! $person) {
                throw new \RuntimeException('Person not found');
            }
            if ($person->shop_id !== $shopId) {
                throw new AuthorizationException('Person belongs to a different shop');
            }

            $account = Account::withoutShopScope()->where('id', $accountId)->lockForUpdate()->first();

            if (! $account) {
                throw new \RuntimeException('Account not found');
            }
            if ($account->shop_id !== $shopId) {
                throw new AuthorizationException('Account belongs to a different shop');
            }

            if (in_array($type, self::CREDIT_TYPES, true)) {
                $balanceDelta = $amount;
                $acctTxType = 'credit';
            } elseif (in_array($type, self::DEBIT_TYPES, true)) {
                $balanceDelta = -$amount;
                $acctTxType = 'debit';
            } else { // adjustment
                $isDebit = $notes !== null && (stripos($notes, 'debit') !== false || stripos($notes, 'decrease') !== false);
                $balanceDelta = $isDebit ? -$amount : $amount;
                $acctTxType = $isDebit ? 'debit' : 'credit';
            }

            $person->current_balance = (float) $person->current_balance + $balanceDelta;
            $person->updated_at = now();
            $person->save();
            $newBalance = (float) $person->current_balance;

            $description = "Amanat/Hawlat: {$type} - {$person->name}";
            if ($purpose !== null && $purpose !== '') {
                $description .= " ({$purpose})";
            }

            $acctTx = Transaction::create([
                'shop_id' => $shopId,
                'account_id' => $accountId,
                'type' => $acctTxType,
                'amount' => $amount,
                'reference_type' => 'personal_ledger',
                'reference_id' => null,
                'description' => $description,
                'date' => $date,
                'created_by' => $uid,
            ]);

            $ledgerTx = PersonalLedgerTransaction::create([
                'shop_id' => $shopId,
                'person_id' => $personId,
                'transaction_type' => $type,
                'amount' => $amount,
                'account_id' => $accountId,
                'payment_method' => $paymentMethod,
                'purpose' => $purpose,
                'notes' => $notes,
                'balance_after' => $newBalance,
                'linked_transaction_id' => $acctTx->id,
                'date' => $date,
                'created_by' => $createdBy,
            ]);

            $acctTx->update(['reference_id' => $ledgerTx->id]);

            return [
                'ledger_transaction_id' => $ledgerTx->id,
                'account_transaction_id' => $acctTx->id,
                'new_balance' => $newBalance,
                'person_name' => $person->name,
            ];
        });
    }
}
