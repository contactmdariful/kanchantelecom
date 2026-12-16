<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Sale;
use App\Models\Transaction;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * change_sale_payment_account(_transaction_id uuid, _new_account_id uuid,
 * _reason text) (confirmed via pg_get_functiondef on 2026-12-16). Moves a
 * sale/sale_change payment leg from one account to another: voids the old
 * transaction, posts a fresh one in the new account, and -- if the moved
 * transaction's account was the sale's own payment_account_id -- updates
 * the sale to point at the new account too.
 *
 * Preserved quirk: if the destination account already holds an active
 * transaction for the same reference_type/reference_id/type (a mixed-
 * payment sale that already has a leg in the target account), the two
 * legs are merged into one combined-amount entry rather than left as two
 * separate active transactions on the same account -- this mirrors the
 * original's own comment that "the ledger allows only one active sale
 * credit per account".
 */
class ChangeSalePaymentAccountService
{
    /**
     * @throws AuthorizationException  not authenticated / not a manager
     * @throws \RuntimeException       business-rule violations (maps to 422)
     */
    public function run(?string $uid, string $transactionId, string $newAccountId, ?string $reason = null): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }

        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::isManager($uid)) {
            throw new AuthorizationException('Only Shop Admin or Manager can change a payment account');
        }

        return DB::transaction(function () use ($uid, $shopId, $transactionId, $newAccountId, $reason) {
            $tx = Transaction::withoutShopScope()->where('id', $transactionId)->lockForUpdate()->first();

            if (! $tx) {
                throw new \RuntimeException('Payment not found');
            }
            if ($tx->shop_id !== $shopId) {
                throw new \RuntimeException('Payment belongs to a different shop');
            }
            if ($tx->status !== 'active') {
                throw new \RuntimeException('This payment entry is already voided');
            }
            if (! in_array($tx->reference_type, ['sale', 'sale_change'], true)) {
                throw new \RuntimeException("Only sale payments can be moved here (got {$tx->reference_type})");
            }
            if ($tx->account_id === $newAccountId) {
                throw new \RuntimeException('The payment is already in this account');
            }

            $sale = Sale::withoutShopScope()->where('id', $tx->reference_id)->where('shop_id', $shopId)->lockForUpdate()->first();

            if (! $sale) {
                throw new \RuntimeException('Sale not found');
            }
            if ($sale->status === 'cancelled') {
                throw new \RuntimeException('This invoice is cancelled — its payments cannot be moved.');
            }

            $newAccount = Account::where('id', $newAccountId)->where('shop_id', $shopId)->first();

            if (! $newAccount) {
                throw new \RuntimeException('Account not found in this shop');
            }
            if ($newAccount->status !== 'active') {
                throw new \RuntimeException("Account \"{$newAccount->name}\" is not active");
            }

            $oldAccount = Account::where('id', $tx->account_id)->first();
            $oldName = $oldAccount->name ?? null;
            $invoiceNo = $sale->business_invoice_no ?: $sale->invoice_no;
            $note = trim((string) $reason) !== '' ? trim($reason) : null;

            $amount = (float) $tx->amount;

            // Mixed payments: if the target account already holds a leg of
            // this same sale, merge the two legs into one entry (the
            // ledger allows only one active sale credit per account).
            $merge = Transaction::withoutShopScope()
                ->where('reference_type', $tx->reference_type)
                ->where('reference_id', $tx->reference_id)
                ->where('account_id', $newAccountId)
                ->where('type', $tx->type)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            $tx->update([
                'status' => 'voided',
                'void_reason' => 'Moved to '.$newAccount->name.($note ? ': '.$note : ''),
                'voided_by' => $uid,
                'voided_at' => now(),
            ]);

            if ($merge) {
                $merge->update([
                    'status' => 'voided',
                    'void_reason' => 'Merged with payment moved from '.($oldName ?? '?'),
                    'voided_by' => $uid,
                    'voided_at' => now(),
                ]);
                $amount += (float) $merge->amount;
            }

            // Account balances for both legs are kept in sync automatically
            // by Transaction's SyncsAccountBalance trait (port of the
            // Postgres trg_transactions_balance_sync trigger).
            $newTransaction = Transaction::create([
                'shop_id' => $shopId,
                'account_id' => $newAccountId,
                'type' => $tx->type,
                'amount' => $amount,
                'reference_type' => $tx->reference_type,
                'reference_id' => $tx->reference_id,
                'description' => $tx->description ?: 'Sale Collection: '.$invoiceNo,
                'date' => $tx->date,
                'note' => $note ?? $tx->note,
                'created_by' => $uid,
            ]);

            if ($tx->reference_type === 'sale' && $sale->payment_account_id === $tx->account_id) {
                $sale->update(['payment_account_id' => $newAccountId]);
            }

            AuditLog::create([
                'shop_id' => $shopId,
                'user_id' => $uid,
                'entity_type' => 'sale',
                'entity_id' => $sale->id,
                'action' => 'change_payment_account',
                'details' => [
                    'invoice_no' => $invoiceNo,
                    'amount' => (float) $tx->amount,
                    'from_account' => $tx->account_id,
                    'from_account_name' => $oldName,
                    'to_account' => $newAccountId,
                    'to_account_name' => $newAccount->name,
                    'old_transaction_id' => $tx->id,
                    'merged_transaction_id' => $merge->id ?? null,
                    'new_transaction_id' => $newTransaction->id,
                    'reason' => $reason ?? '',
                ],
            ]);

            return [
                'success' => true,
                'transaction_id' => $newTransaction->id,
                'from_account' => $tx->account_id,
                'to_account' => $newAccountId,
            ];
        });
    }
}
