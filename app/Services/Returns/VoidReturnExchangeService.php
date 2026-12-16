<?php

namespace App\Services\Returns;

use App\Models\AuditLog;
use App\Models\Due;
use App\Models\DueCollection;
use App\Models\ReturnItem;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\StockItem;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\Inventory\InventoryService;
use App\Services\Sales\CancelSaleService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Port of the Postgres RPC void_return_exchange(_return_id uuid, _reason text),
 * ported against the system's ACTUAL current schema/semantics rather than
 * literally -- see docs/schema-conversion-notes.md for the full account of
 * why. In short: the live Postgres function references columns that do not
 * exist on `transactions` (`is_voided`, `related_module`, `related_id`,
 * `updated_at`) and a function that does not exist at all (`public.log_audit`),
 * so calling it in production throws an error every time -- a pre-existing
 * defect, confirmed via `pg_get_functiondef` + `information_schema.columns`,
 * unrelated to this migration. The UI wires this up as a live "void return"
 * button (ReturnDetailsSheet.tsx), so the intent (reverse a processed
 * return/exchange) is real and live even though the implementation never
 * actually ran successfully in Postgres. This port implements that intent
 * against the transactions table's real columns (`status`/`void_reason`/
 * `voided_by`/`voided_at`, `reference_type`/`reference_id` -- the same
 * columns every other voiding service in this codebase uses) and the real
 * `AuditLog` model in place of the missing `log_audit()`.
 *
 * Everything else -- permission gate, restock-then-reverse-to-sold ordering,
 * reversing the exchange sale via the existing cancel_sale RPC, re-opening
 * dues, and marking the return itself voided/soft-deleted -- mirrors the
 * original's logic and order exactly.
 */
class VoidReturnExchangeService
{
    public function __construct(
        private InventoryService $inventory,
        private CancelSaleService $cancelSale,
    ) {}

    /**
     * @throws AuthorizationException  not authenticated / permission denied
     * @throws \RuntimeException       "Return not found" / "Return is already voided"
     */
    public function run(?string $uid, string $returnId, string $reason): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }

        $shopId = Authz::assertActiveShop($uid);

        if (! (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $shopId, ['shop_admin', 'manager']))) {
            throw new AuthorizationException('Permission denied to void returns');
        }

        return DB::transaction(function () use ($uid, $shopId, $returnId, $reason) {
            $return = SalesReturn::withoutShopScope()
                ->where('id', $returnId)->where('shop_id', $shopId)
                ->lockForUpdate()->first();

            if (! $return) {
                throw new \RuntimeException('Return not found');
            }
            if ($return->is_deleted) {
                throw new \RuntimeException('Return is already voided');
            }

            // 1. Reverse inventory for returned items: take them back OUT of
            // stock (restoring the pre-return "sold" state), unconditionally,
            // matching the original -- it does not re-check each item's
            // original return `condition` before flipping it back to 'sold'.
            $items = ReturnItem::where('return_id', $returnId)->get();

            foreach ($items as $item) {
                if ($item->stock_item_id) {
                    StockItem::withoutShopScope()
                        ->where('id', $item->stock_item_id)
                        ->update(['status' => 'sold', 'sale_id' => $return->sale_id]);
                }

                if ($item->product_id) {
                    // The original literally passes txn_type='inventory_correction',
                    // which is not a valid inventory_txn_type enum value in
                    // Postgres either (confirmed via pg_enum -- the real values
                    // are opening_stock/purchase/purchase_return/sale/
                    // sales_return/stock_adjustment/damage/manual_correction/
                    // transfer_in/transfer_out) -- a second, independent reason
                    // this RPC has never run successfully in production, on top
                    // of the broken transactions-column references. 'manual_correction'
                    // is the closest valid value for "reversing a return by hand".
                    $this->inventory->recordMovement(
                        $uid, $shopId, $item->product_id, 'manual_correction',
                        0, (float) $item->quantity, 0,
                        'return_void', $returnId, "Voiding Return: {$reason}", $item->stock_item_id,
                    );
                }
            }

            // 2. Reverse the exchange sale, if one was created.
            if ($return->exchange_sale_id) {
                $this->cancelSale->run($uid, $return->exchange_sale_id);
            }

            // 3. Void every transaction this return posted (settlement
            // payments from process_return_exchange, reference_type='return').
            // Going through each model's own save() -- not a bulk query
            // builder update -- so SyncsAccountBalance recomputes the
            // affected account's balance from the now-active-only ledger.
            Transaction::where('reference_type', 'return')
                ->where('reference_id', $returnId)
                ->where('status', 'active')
                ->get()
                ->each(fn (Transaction $tx) => $tx->update([
                    'status' => 'voided',
                    'void_reason' => "Return Voided: {$reason}",
                    'voided_by' => $uid,
                    'voided_at' => now(),
                ]));

            // 4. Reverse due adjustments made against the original sale.
            if ($return->sale_id) {
                $sale = Sale::withoutShopScope()->where('id', $return->sale_id)->lockForUpdate()->first();

                if ($sale) {
                    $restoredPaid = (float) $return->total_return_value
                        - (float) $return->due_adjustment_amount
                        - (float) $return->refund_amount;

                    $sale->update([
                        'due_amount' => (float) $sale->due_amount + (float) $return->due_adjustment_amount,
                        'paid_amount' => (float) $sale->paid_amount + $restoredPaid,
                        'status' => 'confirmed',
                    ]);

                    // The note this return wrote on each DueCollection row
                    // (see ProcessReturnExchangeService) is always
                    // "Resolved by Return {returnId} against Invoice ..."
                    // because business_return_no is never populated in this
                    // system (trg_returns_generate_number not yet ported --
                    // same known gap documented elsewhere). That makes the
                    // literal return UUID a reliable match key here, exactly
                    // as the original's `note LIKE 'Resolved by Return '||id||'%'`
                    // relied on the equivalent in Postgres.
                    $dues = Due::withoutShopScope()->where('sale_id', $return->sale_id)->lockForUpdate()->get();

                    foreach ($dues as $due) {
                        $resolvedAmount = (float) DueCollection::withoutShopScope()
                            ->where('due_id', $due->id)
                            ->where('note', 'like', "Resolved by Return {$returnId}%")
                            ->sum('amount');

                        if ($resolvedAmount > 0) {
                            $due->update([
                                'remaining_amount' => (float) $due->remaining_amount + $resolvedAmount,
                                'status' => 'pending',
                            ]);

                            DueCollection::withoutShopScope()
                                ->where('due_id', $due->id)
                                ->where('note', 'like', "Resolved by Return {$returnId}%")
                                ->delete();
                        }
                    }
                }
            }

            // 5. Mark the return itself voided/soft-deleted.
            $return->update([
                'is_deleted' => true,
                'deleted_at' => now(),
                'status' => 'cancelled',
                'notes' => trim(($return->notes ?? '').' [VOIDED: '.$reason.']'),
            ]);

            // 6. Audit log, in place of the missing public.log_audit().
            AuditLog::create([
                'shop_id' => $shopId,
                'user_id' => $uid,
                'action' => 'void',
                'entity_type' => 'return',
                'entity_id' => $returnId,
                'details' => [
                    'reason' => $reason,
                    'return_no' => $return->return_no,
                ],
            ]);

            return ['status' => 'success', 'return_id' => $returnId];
        });
    }
}
