<?php

namespace App\Services\Purchasing;

use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnReplacement;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of pur_cancel_return(_return_id, _reason DEFAULT NULL).
 * Only a 'posted' return can be cancelled. Reverses, in order:
 *
 *  1. every stock_item the return moved OUT (reference_type=
 *     'purchase_return'/movement_type='purchase_return_out') is put
 *     back to 'in_stock' -- but ONLY if it is still 'returned' (the
 *     original's own guard: `WHERE id = _unit AND status = 'returned'`
 *     -- if something already moved that unit on again, e.g. it got
 *     re-sold or re-returned a different way, this silently skips it,
 *     reproduced exactly, not "fixed" to raise an error) -- and a
 *     purchase_return_reversal stock_movement is logged for it
 *     regardless of whether the status restore actually matched a row
 *     (the original's INSERT...SELECT runs unconditionally off
 *     stock_items, not off the UPDATE's row count -- reproduced as a
 *     separate, unconditional movement-log step).
 *  2. every untouched replacement unit (purchase_return_replacements
 *     with a stock_item_id) is deleted outright -- but refuses the
 *     WHOLE cancel if ANY replacement unit's stock_item status is no
 *     longer 'in_stock' (already sold/moved on), exactly like the
 *     original's EXISTS guard inside the loop.
 *  3. the cash refund, if any, is reversed via a debit Transaction
 *     (not a manual Account balance write -- see
 *     CreateQuickPurchaseService's docblock on why: current_balance is
 *     fully derived from the ledger via DerivesAccountBalance/
 *     SyncsAccountBalance, and Transaction::create()'s model event
 *     recomputes it correctly).
 *  4. the return itself is marked 'cancelled', its credit_applied/
 *     cash_refund_amount zeroed, and `_reason` appended to the
 *     existing `reason` column (never replacing it) -- reproduced
 *     exactly via the original's own
 *     `COALESCE(reason,'') || COALESCE(' | Cancelled: ' || _reason, '')`
 *     string-concatenation, including that a NULL `_reason` appends
 *     nothing at all (not even the literal "| Cancelled: " separator).
 */
class PurCancelReturnService
{
    public function run(?string $uid, string $returnId, ?string $reason): void
    {
        DB::transaction(function () use ($uid, $returnId, $reason) {
            $r = PurchaseReturn::withoutShopScope()->where('id', $returnId)->lockForUpdate()->first();
            if (! $r) {
                abort(404, 'return not found');
            }
            if (! (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $r->shop_id, ['shop_admin', 'manager']))) {
                abort(403, 'permission denied');
            }
            if ((string) $r->status !== 'posted') {
                abort(422, 'only posted returns can be cancelled');
            }

            // 1. restore returned units
            $returnedUnitIds = StockMovement::withoutShopScope()
                ->where('reference_type', 'purchase_return')->where('reference_id', $returnId)
                ->where('movement_type', 'purchase_return_out')->whereNotNull('stock_item_id')
                ->pluck('stock_item_id');

            foreach ($returnedUnitIds as $unitId) {
                StockItem::withoutShopScope()->where('id', $unitId)->where('status', 'returned')
                    ->update(['status' => 'in_stock']);

                $si = StockItem::withoutShopScope()->where('id', $unitId)->first(['shop_id', 'id', 'product_id']);
                if ($si) {
                    StockMovement::create([
                        'shop_id' => $si->shop_id,
                        'stock_item_id' => $si->id,
                        'product_id' => $si->product_id,
                        'movement_type' => 'purchase_return_reversal',
                        'reference_type' => 'purchase_return',
                        'reference_id' => $returnId,
                        'quantity' => 1,
                        'note' => "Cancelled return {$r->return_number}",
                        'created_by' => $uid,
                    ]);
                }
            }

            // 2. remove untouched replacement units
            $replacementUnitIds = PurchaseReturnReplacement::query()
                ->where('return_id', $returnId)->whereNotNull('stock_item_id')
                ->pluck('stock_item_id');

            foreach ($replacementUnitIds as $unitId) {
                $used = StockItem::withoutShopScope()->where('id', $unitId)->where('status', '<>', 'in_stock')->exists();
                if ($used) {
                    abort(422, 'A replacement unit from this return has already been used and cannot be reversed');
                }
                StockItem::withoutShopScope()->where('id', $unitId)->delete();
            }

            // 3. reverse the cash refund
            if ((float) ($r->cash_refund_amount ?? 0) > 0 && $r->refund_account_id !== null) {
                Transaction::create([
                    'shop_id' => $r->shop_id,
                    'account_id' => $r->refund_account_id,
                    'type' => 'debit',
                    'amount' => (float) $r->cash_refund_amount,
                    'reference_type' => 'purchase_return_reversal',
                    'reference_id' => $returnId,
                    'description' => "Reversal of supplier refund {$r->return_number}",
                    'created_by' => $uid,
                    'date' => BdDate::today(),
                ]);
            }

            // 4. mark the return cancelled
            $newReasonSuffix = $reason !== null ? ' | Cancelled: '.$reason : '';
            PurchaseReturn::withoutShopScope()->where('id', $returnId)->update([
                'status' => 'cancelled',
                'credit_applied' => 0,
                'cash_refund_amount' => 0,
                'cancelled_at' => now(),
                'cancelled_by' => $uid,
                'reason' => ($r->reason ?? '').$newReasonSuffix,
                'updated_at' => now(),
            ]);
        });
    }
}
