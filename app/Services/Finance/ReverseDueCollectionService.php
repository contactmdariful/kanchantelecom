<?php

namespace App\Services\Finance;

use App\Models\AuditLog;
use App\Models\Due;
use App\Models\DueCollection;
use App\Models\Sale;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * reverse_due_collection(_collection_id uuid, _reason text) (see
 * .schema_raw/functions/due_collection_rpcs.sql for the original source,
 * pulled live from Supabase on 2026-12-16). The public, manager-gated
 * wrapper used to undo a single due payment outside of a full sale
 * cancellation: reverses the ledger via DueCollectionReversalService, rolls
 * back the due/sale balances, and (unlike cancel_sale's own reversal path)
 * deletes the due_collection row itself.
 */
class ReverseDueCollectionService
{
    public function __construct(private DueCollectionReversalService $ledger) {}

    /**
     * @throws AuthorizationException  not authenticated / not a manager
     * @throws \RuntimeException       business-rule violations (maps to 422)
     */
    public function run(?string $uid, string $collectionId, ?string $reason = null): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }

        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::isManager($uid)) {
            throw new AuthorizationException('Only managers can reverse due payments');
        }

        return DB::transaction(function () use ($uid, $shopId, $collectionId, $reason) {
            $collection = DueCollection::withoutShopScope()->where('id', $collectionId)->lockForUpdate()->first();

            if (! $collection) {
                throw new \RuntimeException('Payment not found');
            }
            if ($collection->shop_id !== $shopId) {
                throw new \RuntimeException('Payment belongs to a different shop');
            }

            $due = Due::withoutShopScope()->where('id', $collection->due_id)->lockForUpdate()->first();

            if (! $due) {
                throw new \RuntimeException('Related due record missing');
            }

            $sale = $due->sale_id
                ? Sale::withoutShopScope()->where('id', $due->sale_id)->lockForUpdate()->first()
                : null;

            if ($sale && $sale->status === 'cancelled') {
                throw new \RuntimeException('This invoice is cancelled — its payments were already reversed when it was cancelled.');
            }

            $ledgerResult = $this->ledger->reverse($uid, $collection->id, $reason ?? 'Reversed due collection');

            $newPaid = max(0, (float) $due->paid_amount - (float) $collection->amount);
            $newRemaining = max(0, (float) $due->total_amount - $newPaid);

            $due->update([
                'paid_amount' => $newPaid,
                'remaining_amount' => $newRemaining,
                'status' => $newRemaining <= 0 ? 'paid' : ($newPaid > 0 ? 'partial' : 'pending'),
            ]);

            if ($sale) {
                $sale->update([
                    'paid_amount' => max(0, (float) $sale->paid_amount - (float) $collection->amount),
                    'due_amount' => (float) $sale->due_amount + (float) $collection->amount,
                ]);
            }

            $collectionId2 = $collection->id;
            $amount = (float) $collection->amount;
            $accountId = $collection->account_id;
            $collection->delete();

            $invoiceNo = $sale ? ($sale->business_invoice_no ?: $sale->invoice_no) : null;

            AuditLog::create([
                'shop_id' => $shopId,
                'user_id' => $uid,
                'entity_type' => 'due_collection',
                'entity_id' => $collectionId2,
                'action' => 'reverse',
                'details' => [
                    'due_id' => $due->id,
                    'sale_id' => $due->sale_id,
                    'invoice_no' => $invoiceNo,
                    'amount' => $amount,
                    'account_id' => $accountId,
                    'reason' => $reason ?? '',
                    'restored_due' => $newRemaining,
                    'ledger' => $ledgerResult,
                ],
            ]);

            return [
                'success' => true,
                'due_id' => $due->id,
                'sale_id' => $due->sale_id,
                'restored_remaining' => $newRemaining,
            ];
        });
    }
}
