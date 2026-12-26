<?php

namespace App\Services\Returns;

use App\Models\Due;
use App\Models\DueCollection;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemStockAllocation;
use App\Models\SalesReturn;
use App\Models\ReturnItem;
use App\Models\StockItem;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\BdDate;
use App\Services\Inventory\InventoryService;
use App\Services\Sales\SaleItemsForReturnService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Faithful Laravel port of the Postgres RPC
 * process_return_exchange(_payload jsonb), pulled live from Supabase on
 * 2026-12-16 (see .schema_raw/functions/process_return_exchange.sql).
 *
 * The main entry point for a customer return (refund) or return+exchange
 * against an existing sale: restocks returned units (or scraps/marks
 * damaged, per line), rolls back the original sale's and its due's
 * totals, optionally creates a brand-new "exchange" sale for replacement
 * items, and posts any settlement payments/refunds as transactions.
 *
 * Unlike cancel_sale/cancel_purchase/edit_purchase, this RPC has NO
 * admin-or-super gate in the original -- only `auth.uid() IS NOT NULL`.
 * Preserved exactly: any authenticated shop member can process a return.
 *
 * Posts settlement payments via a plain Transaction::create() with no
 * accompanying manual account-balance UPDATE -- the original itself
 * doesn't do one here either (unlike cancel_purchase/edit_purchase),
 * relying solely on the trigger side effect, so this Laravel port needs
 * no special-case comment about omitting one.
 */
class ProcessReturnExchangeService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * @param  array  $payload  customer_id?, reason?, return_items[], exchange_items[], payments[], sale_id?
     *
     * @throws AuthorizationException  not authenticated / cross-shop
     * @throws \RuntimeException       validation / not found
     */
    public function run(?string $uid, array $payload): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }

        $shopId = Authz::assertActiveShop($uid);

        $customerId = $payload['customer_id'] ?? null;
        $reason = $payload['reason'] ?? null;
        $reason = ($reason === null || $reason === '') ? 'Return/Exchange' : $reason;
        $returnItems = $payload['return_items'] ?? [];
        $exchangeItems = $payload['exchange_items'] ?? [];
        $payments = $payload['payments'] ?? [];
        $saleId = $payload['sale_id'] ?? null;

        if (count($returnItems) === 0) {
            throw new \RuntimeException('No return items supplied');
        }

        if ($saleId === null) {
            foreach ($returnItems as $item) {
                if (! empty($item['sale_id'])) {
                    $saleId = $item['sale_id'];
                    break;
                }
            }
        }

        if ($saleId === null) {
            throw new \RuntimeException('Original invoice reference is missing');
        }

        return DB::transaction(function () use (
            $uid, $shopId, $customerId, $reason, $returnItems, $exchangeItems, $payments, $saleId,
        ) {
            $sale = Sale::withoutShopScope()->where('id', $saleId)->lockForUpdate()->first();

            if (! $sale) {
                throw new \RuntimeException('Sale not found');
            }
            if ($sale->shop_id !== $shopId) {
                throw new AuthorizationException('Invoice does not belong to the active shop');
            }
            if ($sale->status === 'cancelled') {
                throw new \RuntimeException('Cancelled invoices cannot be returned');
            }

            $customerId = $customerId ?: $sale->customer_id;

            $salesReturn = SalesReturn::withoutShopScope()->create([
                'shop_id' => $shopId,
                'sale_id' => $saleId,
                'customer_id' => $customerId,
                'return_type' => count($exchangeItems) > 0 ? 'exchange' : 'refund',
                'reason' => $reason,
                'status' => 'completed',
                'created_by' => $uid,
                'notes' => $reason,
            ]);
            $returnId = $salesReturn->id;

            $totalReturn = 0.0;
            $firstStockId = null;

            // What is left to credit on each line, taken before anything moves.
            $valueLeft = collect(app(SaleItemsForReturnService::class)->run($saleId))
                ->pluck('remaining_value', 'id')->all();

            foreach ($returnItems as $item) {
                $stockId = $item['stock_item_id'] ?? null;
                $saleItemId = $item['sale_item_id'] ?? null;
                $variantId = $item['variant_id'] ?? null;
                $qty = max((float) ($item['quantity'] ?? 1), 1);
                $unitPrice = (float) ($item['unit_price'] ?? 0);
                $retPrice = (float) ($item['return_price'] ?? 0);
                $condition = $item['condition'] ?? null;
                $condition = ($condition === null || $condition === '') ? 'good' : $condition;

                $saleItemQuery = SaleItem::withoutShopScope();
                if ($saleItemId !== null) {
                    $si = $saleItemQuery->where('id', $saleItemId)->where('sale_id', $saleId)->first();
                } else {
                    $si = $saleItemQuery->where('sale_id', $saleId)
                        ->where(function ($q) use ($stockId, $item) {
                            if ($stockId !== null) {
                                $q->where('stock_item_id', $stockId);
                            } else {
                                $q->whereNull('stock_item_id')
                                    ->where('product_id', $item['product_id'] ?? null);
                            }
                        })
                        ->first();
                }

                if (! $si) {
                    throw new \RuntimeException('Original sale line not found on this invoice');
                }

                if ($retPrice < 0 || $retPrice > ($valueLeft[$si->id] ?? 0) + 0.02) {
                    throw new \RuntimeException('Return value is more than the customer paid for this item');
                }
                $valueLeft[$si->id] -= $retPrice;

                $prodId = $si->product_id ?? ($item['product_id'] ?? null);
                $variantId = $variantId ?? $si->variant_id;
                $unitCost = (float) ($si->unit_cost ?? 0);

                $targetStatus = match ($condition) {
                    'good' => 'in_stock',
                    'damaged' => 'damaged',
                    default => 'scrapped',
                };

                $released = 0;
                $lineStockId = null;

                // Never accept back more than was sold on this line, counting
                // earlier returns (the original only guarded serialised units).
                $returnedBefore = (float) ReturnItem::where('sale_item_id', $si->id)
                    ->whereIn('return_id', SalesReturn::withoutShopScope()->where('sale_id', $saleId)
                        ->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', false))->select('id'))
                    ->sum('quantity');
                if ($returnedBefore + $qty > (float) $si->quantity) {
                    throw new \RuntimeException('Return quantity is more than the quantity still with the customer');
                }

                if ($prodId !== null) {
                    $allocationsQuery = SaleItemStockAllocation::withoutShopScope()
                        ->where('sale_item_id', $si->id)
                        ->where('shop_id', $shopId)
                        ->whereHas('stockItem', fn ($q) => $q->where('status', 'sold'))
                        ->with('stockItem');

                    if ($stockId !== null) {
                        $allocationsQuery->orderByRaw('(stock_item_id = ?) DESC', [$stockId]);
                    }

                    $allocations = $allocationsQuery->orderBy('created_at')->take((int) $qty)->get();

                    foreach ($allocations as $alloc) {
                        $stockItem = $alloc->stockItem;

                        StockItem::withoutShopScope()->where('id', $stockItem->id)->where('shop_id', $shopId)
                            ->update(['status' => $targetStatus, 'sale_id' => null]);

                        $alloc->delete();

                        if ($condition === 'good') {
                            $this->inventory->recordMovement(
                                $uid, $shopId, $prodId, 'sales_return',
                                1, 0, (float) ($stockItem->cost_price ?? $unitCost),
                                'return', $returnId, 'Restocked from return', $stockItem->id, $variantId,
                            );
                        }

                        $released++;
                        $lineStockId = $lineStockId ?? $stockItem->id;
                        $firstStockId = $firstStockId ?? $stockItem->id;
                    }

                    if ($released === 0 && $stockId !== null) {
                        $updated = StockItem::withoutShopScope()
                            ->where('id', $stockId)->where('shop_id', $shopId)->where('status', 'sold')
                            ->update(['status' => $targetStatus, 'sale_id' => null]);

                        if ($updated > 0) {
                            $released = 1;
                            $lineStockId = $stockId;
                            $firstStockId = $firstStockId ?? $stockId;

                            if ($condition === 'good') {
                                $this->inventory->recordMovement(
                                    $uid, $shopId, $prodId, 'sales_return',
                                    1, 0, $unitCost,
                                    'return', $returnId, 'Restocked from return (legacy line)', $stockId, $variantId,
                                );
                            }
                        }
                    }

                    if ($released === 0 && $condition === 'good' && ! ($si->is_extra_line ?? false)) {
                        $this->inventory->recordMovement(
                            $uid, $shopId, $prodId, 'sales_return',
                            $qty, 0, $unitCost,
                            'return', $returnId, 'Restocked from return (quantity tracked)', null, $variantId,
                        );
                    }
                }

                ReturnItem::create([
                    'return_id' => $returnId,
                    'stock_item_id' => $stockId ?? $lineStockId,
                    'product_id' => $prodId,
                    'variant_id' => $variantId,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'return_price' => $retPrice,
                    'refund_amount' => $retPrice,
                    'condition' => $condition,
                    'sale_item_id' => $si->id,
                    'original_unit_cost' => $unitCost,
                    'original_unit_revenue' => $unitPrice,
                    'cogs_reversal' => $condition === 'good' ? $unitCost * $qty : 0,
                    'revenue_reversal' => $retPrice,
                ]);

                $totalReturn += $retPrice;
            }

            // The returned value first clears what is still owed on this
            // invoice; only the rest is money the customer can use.
            $totalReturn = round(min($totalReturn, (float) $sale->total_amount), 2);
            $dueResolved = round(min($totalReturn, max((float) $sale->due_amount, 0)), 2);
            $applied = round(min($totalReturn - $dueResolved, (float) $sale->paid_amount), 2);

            $oldTotalAmount = (float) $sale->total_amount;

            $sale->subtotal = max((float) $sale->subtotal - $totalReturn, 0);
            $sale->total_amount = max($oldTotalAmount - $totalReturn, 0);
            $sale->paid_amount = max((float) $sale->paid_amount - $applied, 0);
            $sale->due_amount = max((float) $sale->due_amount - $dueResolved, 0);
            if ((float) ($sale->change_amount ?? 0) > 0) {
                $sale->customer_paid = max((float) ($sale->customer_paid ?? 0) - $applied, 0);
            }
            $sale->status = ($oldTotalAmount - $totalReturn) <= 0.01 ? 'returned' : 'partially_returned';
            $sale->save();

            $dues = Due::withoutShopScope()->where('sale_id', $saleId)->lockForUpdate()->get();
            foreach ($dues as $due) {
                $newRemaining = max((float) $due->remaining_amount - $dueResolved, 0);

                $due->update([
                    'total_amount' => max((float) $due->total_amount - $totalReturn, 0),
                    'paid_amount' => max((float) $due->paid_amount - $applied, 0),
                    'remaining_amount' => $newRemaining,
                    'status' => $newRemaining <= 0.01 ? 'resolved' : 'partial',
                ]);

                if ($dueResolved > 0) {
                    $returnNo = $salesReturn->business_return_no ?: $returnId;
                    $invoiceNo = $sale->business_invoice_no ?: ($sale->invoice_no ?: 'N/A');

                    DueCollection::withoutShopScope()->create([
                        'shop_id' => $shopId,
                        'due_id' => $due->id,
                        'amount' => $dueResolved,
                        'date' => BdDate::today(),
                        'note' => "Resolved by Return {$returnNo} against Invoice {$invoiceNo}",
                        'resolution_type' => 'return_cancellation',
                        'created_by' => $uid,
                    ]);
                }
            }

            $credit = $applied;

            $newPayments = 0.0;
            $refunds = 0.0;
            foreach ($payments as $pay) {
                $amt = (float) ($pay['amount'] ?? 0);
                if ($amt > 0) {
                    $newPayments += $amt;
                } elseif ($amt < 0) {
                    $refunds += abs($amt);
                }
            }

            $exchangeTotal = 0.0;
            $exchangeSaleId = null;

            foreach ($exchangeItems as $e) {
                $exchangeTotal += (float) ($e['unit_price'] ?? 0) * max((float) ($e['quantity'] ?? 1), 1);
            }
            $exchangeTotal = round($exchangeTotal, 2);

            // Money in and out must match the two sides of the exchange: any
            // credit not spent on new items goes back to the customer, and
            // nobody is charged more than the difference.
            $mustRefund = round(max($credit - $exchangeTotal, 0), 2);
            $mayCollect = round(max($exchangeTotal - $credit, 0), 2);
            if (abs($refunds - $mustRefund) > 0.02) {
                throw new \RuntimeException('Refund must be exactly '.number_format($mustRefund, 2).' for this return');
            }
            if ($newPayments > $mayCollect + 0.02) {
                throw new \RuntimeException('Payment cannot be more than '.number_format($mayCollect, 2));
            }
            if (! $customerId && $mayCollect - $newPayments > 0.02) {
                throw new \RuntimeException('Select a customer to keep a due on this exchange');
            }

            if (count($exchangeItems) > 0) {
                $exchangePaid = min($credit + $newPayments, $exchangeTotal);
                $exchangeDue = max($exchangeTotal - $exchangePaid, 0);

                $invoiceNo = $sale->business_invoice_no ?: ($sale->invoice_no ?: 'N/A');
                $returnNo = $salesReturn->business_return_no ?: $returnId;

                $exchangeSale = Sale::withoutShopScope()->create([
                    'shop_id' => $shopId,
                    'customer_id' => $customerId,
                    'invoice_no' => 'EXC-'.\Illuminate\Support\Carbon::now('Asia/Dhaka')->format('Ymd').'-'.substr(str_replace('-', '', (string) Str::uuid()), 0, 6),
                    'date' => BdDate::today(),
                    'status' => 'confirmed',
                    'sale_type' => 'mixed',
                    'subtotal' => $exchangeTotal,
                    'discount_amount' => 0,
                    'total_amount' => $exchangeTotal,
                    'paid_amount' => $exchangePaid,
                    'due_amount' => $exchangeDue,
                    'notes' => "Exchange against Invoice {$invoiceNo} | Return {$returnNo}",
                    'created_by' => $uid,
                ]);
                $exchangeSaleId = $exchangeSale->id;

                foreach ($exchangeItems as $e) {
                    $stockId = $e['stock_item_id'] ?? null;
                    $prodId = $e['product_id'] ?? null;
                    $variantId = $e['variant_id'] ?? null;
                    $qty = max((float) ($e['quantity'] ?? 1), 1);
                    $unitPrice = (float) ($e['unit_price'] ?? 0);
                    $unitCost = 0.0;

                    if ($stockId !== null) {
                        // Matches the original exactly: a plain SELECT (no
                        // "not found" check of its own) -- a nonexistent
                        // stock_item_id leaves the shop_id comparison below
                        // as "null IS DISTINCT FROM v_shop", which is true,
                        // so it raises the *shop-mismatch* message, not a
                        // separate "not found" one.
                        $stockItem = StockItem::withoutShopScope()->where('id', $stockId)->lockForUpdate()->first();

                        // Unconditional overwrite, exactly like Postgres'
                        // `SELECT ... INTO` -- even when no row is found it
                        // still assigns (NULL) to every target variable, so
                        // a bad stock_item_id wipes out whatever product_id/
                        // variant_id the payload supplied too.
                        $unitCost = (float) ($stockItem?->cost_price ?? 0);
                        $prodId = $stockItem?->product_id;
                        $variantId = $stockItem?->variant_id;

                        if (($stockItem->shop_id ?? null) !== $shopId) {
                            throw new AuthorizationException('Replacement unit does not belong to the active shop');
                        }

                        $updated = StockItem::withoutShopScope()
                            ->where('id', $stockId)
                            ->whereIn('status', ['in_stock', 'returned'])
                            ->update(['status' => 'sold', 'sale_id' => $exchangeSaleId]);

                        if ($updated === 0) {
                            throw new \RuntimeException('Replacement unit is no longer available');
                        }
                    }

                    $productName = $prodId ? Product::withoutShopScope()->where('id', $prodId)->value('name') : null;

                    $exchangeSaleItem = SaleItem::withoutShopScope()->create([
                        'shop_id' => $shopId,
                        'sale_id' => $exchangeSaleId,
                        'product_id' => $prodId,
                        'variant_id' => $variantId,
                        'stock_item_id' => $stockId,
                        'quantity' => (int) $qty,
                        'unit_price' => $unitPrice,
                        'discount' => 0,
                        'total' => $unitPrice * $qty,
                        'product_name' => $productName,
                        'unit_cost' => $unitCost,
                        'total_cost' => $unitCost * $qty,
                        'gross_amount' => $unitPrice * $qty,
                        'discount_amount' => 0,
                        'net_amount' => $unitPrice * $qty,
                        'profit_amount' => ($unitPrice - $unitCost) * $qty,
                        'calculation_source' => 'return_exchange',
                        'cost_status' => $unitCost > 0 ? 'resolved' : 'unknown',
                    ]);

                    if ($stockId !== null) {
                        SaleItemStockAllocation::withoutShopScope()->create([
                            'shop_id' => $shopId,
                            'sale_id' => $exchangeSaleId,
                            'sale_item_id' => $exchangeSaleItem->id,
                            'stock_item_id' => $stockId,
                            'unit_cost' => $unitCost,
                        ]);
                    }

                    $this->inventory->recordMovement(
                        $uid, $shopId, $prodId, 'sale',
                        0, $qty, $unitCost,
                        'sale', $exchangeSaleId, 'Exchange out', $stockId, $variantId,
                    );
                }

                if ($exchangeDue > 0 && $customerId !== null) {
                    Due::withoutShopScope()->create([
                        'shop_id' => $shopId,
                        'customer_id' => $customerId,
                        'sale_id' => $exchangeSaleId,
                        'total_amount' => $exchangeTotal,
                        'paid_amount' => $exchangePaid,
                        'remaining_amount' => $exchangeDue,
                        'status' => 'pending',
                    ]);
                }
            }

            foreach ($payments as $pay) {
                $accountId = $pay['account_id'] ?? null;
                $amt = (float) ($pay['amount'] ?? 0);

                if ($amt === 0.0) {
                    continue;
                }

                if ($accountId === null) {
                    throw new \RuntimeException('Settlement account is required');
                }

                $acctShop = \App\Models\Account::withoutShopScope()->where('id', $accountId)->value('shop_id');

                if ($acctShop !== $shopId) {
                    throw new AuthorizationException('Settlement account does not belong to the active shop');
                }

                Transaction::create([
                    'shop_id' => $shopId,
                    'account_id' => $accountId,
                    'type' => $amt > 0 ? 'credit' : 'debit',
                    'amount' => abs($amt),
                    'description' => ($pay['description'] ?? null) ?: 'Return / Exchange settlement',
                    'reference_type' => 'return',
                    'reference_id' => $returnId,
                    'created_by' => $uid,
                    'date' => BdDate::today(),
                ]);
            }

            $salesReturn->update([
                'total_return_value' => $totalReturn,
                'due_adjustment_amount' => $dueResolved,
                'refund_amount' => $refunds,
                'exchange_value' => $exchangeTotal,
                'exchange_sale_id' => $exchangeSaleId,
                'stock_item_id' => $salesReturn->stock_item_id ?: $firstStockId,
            ]);

            return [
                'return_id' => $returnId,
                'sale_id' => $saleId,
                'total_return_value' => $totalReturn,
                'resolved_due' => $dueResolved,
                'refundable_credit' => $credit,
                'exchange_sale_id' => $exchangeSaleId,
                'refund_amount' => $refunds,
                'status' => 'success',
            ];
        });
    }
}
