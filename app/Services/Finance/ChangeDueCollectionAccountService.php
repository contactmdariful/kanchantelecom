<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Due;
use App\Models\DueCollection;
use App\Models\Sale;
use App\Models\Transaction;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * change_due_collection_account(_collection_id uuid, _new_account_id uuid,
 * _reason text) (see .schema_raw/functions/due_collection_rpcs.sql for the
 * original source, pulled live from Supabase on 2026-12-16). Moves a due
 * payment from one account to another: reverses it out of the old account
 * via DueCollectionReversalService, posts a fresh credit into the new
 * account, and updates the due_collection's account_id.
 */
class ChangeDueCollectionAccountService
{
    public function __construct(private DueCollectionReversalService $ledger) {}

    /**
     * @throws AuthorizationException  not authenticated / not a manager
     * @throws \RuntimeException       business-rule violations (maps to 422)
     */
    public function run(?string $uid, string $collectionId, string $newAccountId, ?string $reason = null): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }

        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::isManager($uid)) {
            throw new AuthorizationException('Only Shop Admin or Manager can change a payment account');
        }

        return DB::transaction(function () use ($uid, $shopId, $collectionId, $newAccountId, $reason) {
            $collection = DueCollection::withoutShopScope()->where('id', $collectionId)->lockForUpdate()->first();

            if (! $collection) {
                throw new \RuntimeException('Payment not found');
            }
            if ($collection->shop_id !== $shopId) {
                throw new \RuntimeException('Payment belongs to a different shop');
            }

            $due = Due::withoutShopScope()->where('id', $collection->due_id)->first();
            $sale = $due && $due->sale_id ? Sale::withoutShopScope()->where('id', $due->sale_id)->first() : null;
            $invoiceNo = $sale ? ($sale->business_invoice_no ?: $sale->invoice_no) : null;

            if ($sale && $sale->status === 'cancelled') {
                throw new \RuntimeException('This invoice is cancelled — its payments cannot be moved.');
            }
            if ($collection->account_id === $newAccountId) {
                throw new \RuntimeException('The payment is already in this account');
            }

            $newAccount = Account::where('id', $newAccountId)->where('shop_id', $shopId)->first();

            if (! $newAccount) {
                throw new \RuntimeException('Account not found in this shop');
            }
            if ($newAccount->status !== 'active') {
                throw new \RuntimeException("Account \"{$newAccount->name}\" is not active");
            }

            $oldAccount = Account::where('id', $collection->account_id)->first();
            $oldName = $oldAccount->name ?? null;

            $reasonSuffix = trim((string) $reason) !== '' ? ': '.trim($reason) : '';
            $collectionDate = $collection->date?->toDateString();
            $ledgerResult = $this->ledger->reverse($uid, $collection->id, 'Moved to '.$newAccount->name.$reasonSuffix, $collectionDate);

            // Account balance for the new leg is kept in sync automatically
            // by Transaction's SyncsAccountBalance trait (port of the
            // Postgres trg_transactions_balance_sync trigger).
            $newTransaction = Transaction::create([
                'shop_id' => $shopId,
                'account_id' => $newAccountId,
                'type' => 'credit',
                'amount' => $collection->amount,
                'reference_type' => 'due_collection',
                'reference_id' => $collection->due_id,
                'description' => 'Due collection: '.($invoiceNo ?? '').' (moved from '.($oldName ?? '?').')',
                'date' => $collectionDate,
                'note' => trim((string) $reason) !== '' ? $reason : null,
                'created_by' => $uid,
            ]);

            $collection->update(['account_id' => $newAccountId]);

            AuditLog::create([
                'shop_id' => $shopId,
                'user_id' => $uid,
                'entity_type' => 'due_collection',
                'entity_id' => $collection->id,
                'action' => 'change_account',
                'details' => [
                    'invoice_no' => $invoiceNo,
                    'amount' => (float) $collection->amount,
                    'from_account' => $oldAccount->id ?? null,
                    'from_account_name' => $oldName,
                    'to_account' => $newAccountId,
                    'to_account_name' => $newAccount->name,
                    'reason' => $reason ?? '',
                    'ledger' => $ledgerResult,
                    'new_transaction_id' => $newTransaction->id,
                ],
            ]);

            return [
                'success' => true,
                'collection_id' => $collection->id,
                'from_account' => $oldAccount->id ?? null,
                'to_account' => $newAccountId,
            ];
        });
    }
}
