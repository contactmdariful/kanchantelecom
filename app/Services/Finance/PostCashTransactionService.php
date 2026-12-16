<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Faithful Laravel port of the Postgres RPC
 * post_cash_transaction(p_kind, p_account_id, p_amount, p_counter_account_id,
 * p_date, p_note) -- a manual "Cash In" / "Cash Out" entry, optionally
 * linked to a counter-account (an internal transfer between two of the
 * shop's own accounts, posted as a matched pair of transactions sharing
 * one reference_id).
 *
 * The original posts both legs with a single bare `INSERT ... VALUES
 * (...), (...)` and otherwise does no manual balance math at all --
 * SyncsAccountBalance/DerivesAccountBalance recompute each affected
 * account's balance from the ledger automatically once each Transaction
 * row is saved, same as every other service in this port.
 */
class PostCashTransactionService
{
    /**
     * @throws AuthorizationException  not authenticated / not a shop member / cross-shop account
     * @throws \RuntimeException       invalid kind / amount / account not found / same account used twice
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

        $kind = (string) ($payload['kind'] ?? '');
        $accountId = (string) ($payload['account_id'] ?? '');
        $amount = (float) ($payload['amount'] ?? 0);
        $counterAccountId = $payload['counter_account_id'] ?? null;
        $date = $payload['date'] ?? BdDate::today();
        $note = isset($payload['note']) ? trim((string) $payload['note']) : null;
        $note = ($note === '') ? null : $note;

        if (! in_array($kind, ['cash_in', 'cash_out'], true)) {
            throw new \RuntimeException("Invalid transaction kind {$kind}");
        }
        if ($amount <= 0) {
            throw new \RuntimeException('Amount must be greater than 0');
        }

        return DB::transaction(function () use ($uid, $shopId, $kind, $accountId, $amount, $counterAccountId, $date, $note) {
            $account = Account::withoutShopScope()->where('id', $accountId)->lockForUpdate()->first();

            if (! $account) {
                throw new \RuntimeException('Account not found');
            }
            if ($account->shop_id !== $shopId) {
                throw new AuthorizationException('Account belongs to a different shop');
            }

            $base = $kind === 'cash_in' ? 'Cash In' : 'Cash Out';
            $primaryType = $kind === 'cash_in' ? 'credit' : 'debit';

            if ($counterAccountId === null) {
                $tx = Transaction::create([
                    'shop_id' => $shopId,
                    'account_id' => $account->id,
                    'type' => $primaryType,
                    'amount' => $amount,
                    'reference_type' => 'manual',
                    'reference_id' => null,
                    'description' => $base,
                    'date' => $date,
                    'note' => $note,
                    'created_by' => $uid,
                ]);

                return ['transaction_id' => $tx->id, 'reference_id' => null];
            }

            if ($counterAccountId === $accountId) {
                throw new \RuntimeException('Counter-account must be different from the main account');
            }

            $counterAccount = Account::withoutShopScope()->where('id', $counterAccountId)->lockForUpdate()->first();

            if (! $counterAccount) {
                throw new \RuntimeException('Counter-account not found');
            }
            if ($counterAccount->shop_id !== $shopId) {
                throw new AuthorizationException('Counter-account belongs to a different shop');
            }

            $refType = $kind === 'cash_in' ? 'cash_in_linked' : 'cash_out_linked';
            $linkedBase = 'Linked '.$base;
            $refId = (string) Str::uuid();
            $counterType = $kind === 'cash_in' ? 'debit' : 'credit';

            Transaction::create([
                'shop_id' => $shopId,
                'account_id' => $account->id,
                'type' => $primaryType,
                'amount' => $amount,
                'reference_type' => $refType,
                'reference_id' => $refId,
                'description' => "{$linkedBase} (from/to {$counterAccount->name})",
                'date' => $date,
                'note' => $note,
                'created_by' => $uid,
            ]);

            Transaction::create([
                'shop_id' => $shopId,
                'account_id' => $counterAccount->id,
                'type' => $counterType,
                'amount' => $amount,
                'reference_type' => $refType,
                'reference_id' => $refId,
                'description' => "{$linkedBase} (paired with {$account->name})",
                'date' => $date,
                'note' => $note,
                'created_by' => $uid,
            ]);

            return ['reference_id' => $refId];
        });
    }
}
