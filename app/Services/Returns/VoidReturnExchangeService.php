<?php

namespace App\Services\Returns;

use App\Models\AuditLog;
use App\Models\Due;
use App\Models\DueCollection;
use App\Models\DamagedItem;
use App\Models\SaleItemStockAllocation;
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
                    $unit = StockItem::withoutShopScope()->where('id', $item->stock_item_id)->lockForUpdate()->first();
                    $expected = match ($item->condition) {
                        'damaged' => 'damaged',
                        'scrap' => 'scrapped',
                        default => 'in_stock',
                    };
                    // Sold again / sent to the supplier since the return: taking
                    // it back would silently steal it from that other record.
                    if ($unit && $unit->status !== $expected) {
                        throw new \RuntimeException('Cannot void this return: a returned unit has since been sold or moved.');
                    }
                    StockItem::withoutShopScope()
                        ->where('id', $item->stock_item_id)
                        ->update(['status' => 'sold', 'sale_id' => $return->sale_id]);

                    if ($item->sale_item_id) {
                        SaleItemStockAllocation::withoutShopScope()->firstOrCreate(
                            ['stock_item_id' => $item->stock_item_id, 'sale_item_id' => $item->sale_item_id],
                            ['shop_id' => $shopId, 'sale_id' => $return->sale_id, 'unit_cost' => $item->original_unit_cost ?? 0],
                        );
                    }
                    if (in_array($item->condition, ['damaged', 'scrap'], true)) {
                        DamagedItem::withoutShopScope()->where('stock_item_id', $item->stock_item_id)
                            ->where('reason', 'like', 'Customer return%')->delete();
                    }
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
                    // Exact mirror of what process_return_exchange took off.
                    $total = (float) $return->total_return_value;
                    $dueAdj = (float) $return->due_adjustment_amount;
                    $applied = max($total - $dueAdj, 0);
                    $otherReturns = SalesReturn::withoutShopScope()->where('sale_id', $sale->id)
                        ->where('id', '!=', $returnId)
                        ->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', false))->exists();

                    $sale->subtotal = (float) $sale->subtotal + $total;
                    $sale->total_amount = (float) $sale->total_amount + $total;
                    $sale->due_amount = (float) $sale->due_amount + $dueAdj;
                    $sale->paid_amount = (float) $sale->paid_amount + $applied;
                    if ((float) ($sale->change_amount ?? 0) > 0) {
                        $sale->customer_paid = (float) ($sale->customer_paid ?? 0) + $applied;
                    }
                    $sale->status = $otherReturns ? 'partially_returned' : 'confirmed';
                    $sale->save();

                    foreach (Due::withoutShopScope()->where('sale_id', $sale->id)->lockForUpdate()->get() as $due) {
                        $due->update([
                            'total_amount' => (float) $due->total_amount + $total,
                            'paid_amount' => (float) $due->paid_amount + $applied,
                        ]);
                    }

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
                        $mine = fn () => DueCollection::withoutShopScope()->where('due_id', $due->id)
                            ->where(function ($q) use ($returnId, $return) {
                                $q->where('note', 'like', "Resolved by Return {$returnId}%");
                                if ($return->business_return_no) {
                                    $q->orWhere('note', 'like', "Resolved by Return {$return->business_return_no} %");
                                }
                            });
                        $resolvedAmount = (float) $mine()->sum('amount');

                        if ($resolvedAmount > 0) {
                            $due->update([
                                'remaining_amount' => (float) $due->remaining_amount + $resolvedAmount,
                                'status' => 'pending',
                            ]);

                            $mine()->delete();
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
