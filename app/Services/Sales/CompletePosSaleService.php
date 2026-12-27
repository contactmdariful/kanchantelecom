<?php

namespace App\Services\Sales;

use App\Models\Customer;
use App\Models\Due;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemStockAllocation;
use App\Models\StockItem;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC complete_pos_sale(_payload jsonb)
 * (see .schema_raw/functions/complete_pos_sale.sql for the original, pulled
 * live from Supabase on 2026-12-16). Every validation rule, error message,
 * COGS-resolution order, inventory-allocation strategy (exact unit first,
 * then FIFO by created_at) and financial-posting rule is kept identical.
 *
 * Differences forced by the platform, not by choice:
 *  - Postgres `FOR UPDATE SKIP LOCKED` -> MySQL `FOR UPDATE SKIP LOCKED`
 *    (MySQL 8+ supports the same clause; passed through verbatim).
 *  - `current_shop_id()`/`auth.uid()` -> Authz::currentShopId()/the
 *    authenticated user's id, passed in explicitly.
 *  - `bd_today()` default on sales.date -> BdDate::today(), set explicitly
 *    (the Phase 1 migration could not carry over that Postgres-specific
 *    default; see docs/schema-conversion-notes.md).
 */
class CompletePosSaleService
{
    /**
     * @throws AuthorizationException  when not authenticated/not authorized (maps to 401/403)
     * @throws \RuntimeException       for business-rule violations (maps to 422)
     */
    public function run(?string $uid, array $payload): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }

        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::canCompletePosSale($uid)) {
            throw new AuthorizationException('Not authorized to complete POS sale');
        }

        return DB::transaction(function () use ($uid, $shopId, $payload) {
            $invoiceNo = (string) ($payload['invoice_no'] ?? '');
            $customerId = $payload['customer_id'] ?? null;
            $saleType = $payload['sale_type'] ?? 'cash';
            $paid = (float) ($payload['paid_amount'] ?? 0);
            $notes = $payload['notes'] ?? null;
            $items = $payload['items'] ?? [];
            $payments = $payload['payments'] ?? [];
            $change = $payload['change'] ?? [];
            $changeAcct = $change['account_id'] ?? null;
            $changeAmt = (float) ($change['amount'] ?? 0);
            $customerPaid = (float) ($payload['customer_paid'] ?? ($paid + $changeAmt));

            if (count($items) === 0) {
                throw new \RuntimeException('Cart is empty');
            }
            if ($invoiceNo === '') {
                throw new \RuntimeException('Missing invoice number');
            }
            if (abs($customerPaid - $changeAmt - $paid) > 0.01) {
                throw new \RuntimeException(sprintf(
                    'Financial reconciliation failed: Tendered (%s) - Change (%s) != Net Paid (%s)',
                    $customerPaid, $changeAmt, $paid
                ));
            }

            $subtotal = 0.0;
            $totalDiscount = 0.0;
            foreach ($items as $item) {
                $qty = (int) ($item['quantity'] ?? 1);
                $unitPrice = (float) ($item['unit_price'] ?? 0);
                $lineDisc = (float) ($item['discount'] ?? 0);
                $subtotal += $qty * $unitPrice;
                $totalDiscount += $lineDisc;
            }
            $totalDiscount = max($totalDiscount, (float) ($payload['discount_amount'] ?? 0));

            $total = $subtotal - $totalDiscount;
            $due = $total - $paid;

            if (! $customerId) {
                // New shops create the walk-in customer as 'walkin'.
                $customerId = Customer::whereIn('customer_type', ['walkin', 'walk_in'])
                    ->where('shop_id', $shopId)
                    ->value('id');
            }

            $sale = Sale::create([
                'shop_id' => $shopId,
                'customer_id' => $customerId,
                'invoice_no' => $invoiceNo,
                'date' => BdDate::today(),
                'sale_type' => $saleType,
                'status' => 'confirmed',
                'subtotal' => $subtotal,
                'discount_amount' => $totalDiscount,
                'total_amount' => $total,
                'paid_amount' => $paid,
                'due_amount' => $due,
                'notes' => $notes,
                'created_by' => $uid,
                'customer_paid' => $customerPaid,
                'change_amount' => $changeAmt,
            ]);

            foreach ($items as $item) {
                $this->postSaleItem($sale, $shopId, $invoiceNo, $item);
            }

            $this->postPayments($sale, $shopId, $invoiceNo, $payments, $customerPaid);

            if ($changeAmt > 0 && $changeAcct) {
                // Account balance is kept in sync automatically by
                // Transaction's SyncsAccountBalance trait (port of the
                // Postgres trg_transactions_balance_sync trigger) -- no
                // manual balance update here.
                Transaction::create([
                    'shop_id' => $shopId,
                    'account_id' => $changeAcct,
                    'type' => 'debit',
                    'amount' => $changeAmt,
                    'description' => 'Change Returned: '.$invoiceNo,
                    'reference_type' => 'sale_change',
                    'reference_id' => $sale->id,
                    'date' => $sale->date,
                ]);
            }

            if ($due > 0) {
                Due::create([
                    'shop_id' => $shopId,
                    'customer_id' => $customerId,
                    'sale_id' => $sale->id,
                    'total_amount' => $total,
                    'paid_amount' => $paid,
                    'remaining_amount' => $due,
                    'status' => 'pending',
                ]);
            }

            return [
                'sale_id' => $sale->id,
                'invoice_no' => $invoiceNo,
                'status' => 'confirmed',
            ];
        });
    }

    private function postSaleItem(Sale $sale, string $shopId, string $invoiceNo, array $item): void
    {
        $stockId = $item['stock_item_id'] ?? null;
        $productId = $item['product_id'] ?? null;
        $variantId = $item['variant_id'] ?? null;
        $qty = max((int) ($item['quantity'] ?? 1), 1);
        $unitPrice = (float) ($item['unit_price'] ?? 0);
        $lineDisc = (float) ($item['discount'] ?? 0);
        $isExtra = (bool) ($item['is_extra_line'] ?? false);
        $extraKind = $item['extra_line_kind'] ?? null;
        $extraCost = (float) ($item['extra_line_cost'] ?? 0);

        // Loose stock of an expiry product leaves in expiry order, whichever
        // identical unit the till happened to pick.
        if ($stockId && ! $isExtra && $productId) {
            $product = Product::where('id', $productId)->first(['id', 'has_expiry', 'track_type']);
            if ($product?->has_expiry && ! in_array($product->track_type, ['imei', 'serial'], true)) {
                $first = StockItem::where('shop_id', $shopId)->where('product_id', $productId)
                    ->where('status', 'in_stock')
                    ->when($variantId, fn ($q) => $q->where('variant_id', $variantId))
                    ->tap(fn ($q) => $this->earliestExpiryFirst($q))
                    ->value('id');
                $stockId = $first ?? $stockId;
            }
        }

        $cogs = 0.0;
        $costStatus = 'verified';

        if ($isExtra) {
            $cogs = $extraKind === 'product' ? $extraCost : 0.0;
        } elseif ($stockId) {
            $cogs = (float) (StockItem::where('id', $stockId)->value('cost_price') ?? 0);
        } elseif ($productId) {
            $cogs = (float) (Product::where('id', $productId)->value('cost_price') ?? 0);
            if ($cogs == 0.0) {
                $cogs = (float) (PurchaseItem::join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                    ->where('purchase_items.product_id', $productId)
                    ->whereIn('purchases.status', ['confirmed', 'received'])
                    ->orderByDesc('purchases.date')
                    ->value('purchase_items.unit_cost') ?? 0);
            }
        }

        if ($cogs == 0.0) {
            $costStatus = 'missing';
        }

        $gross = $qty * $unitPrice;
        $net = $gross - $lineDisc;
        $profit = $net - ($cogs * $qty);

        $saleItem = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $productId,
            'variant_id' => $variantId,
            'stock_item_id' => $stockId,
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'discount' => $lineDisc,
            'total' => $net,
            'is_extra_line' => $isExtra,
            'extra_line_label' => $item['extra_line_label'] ?? null,
            'extra_line_kind' => $extraKind,
            'extra_line_cost' => $extraCost,
            'shop_id' => $shopId,
            'unit_cost' => $cogs,
            'total_cost' => $cogs * $qty,
            'gross_amount' => $gross,
            'discount_amount' => $lineDisc,
            'net_amount' => $net,
            'profit_amount' => $profit,
            'cost_status' => $costStatus,
        ]);

        if (! $isExtra && ($stockId || $productId)) {
            $this->allocateInventory($sale, $shopId, $invoiceNo, $saleItem, $stockId, $productId, $variantId, $qty, $cogs);
        }
    }

    private function earliestExpiryFirst($query): void
    {
        $expiry = '(SELECT b.expiry_date FROM inventory_batches b WHERE b.id = stock_items.batch_id)';
        $query->orderByRaw("{$expiry} IS NULL")->orderByRaw($expiry)->orderBy('created_at')->orderBy('id');
    }

    private function allocateInventory(Sale $sale, string $shopId, string $invoiceNo, SaleItem $saleItem, ?string $stockId, ?string $productId, ?string $variantId, int $qty, float $cogs): void
    {
        $allocIds = [];

        if ($stockId) {
            $pick = StockItem::where('id', $stockId)
                ->where('shop_id', $shopId)
                ->where('status', 'in_stock')
                ->lockForUpdate()
                ->value('id');

            if (! $pick) {
                throw new \RuntimeException('Selected unit is no longer available in stock');
            }
            $allocIds[] = $pick;
        }

        $need = $qty - count($allocIds);

        if ($need > 0 && $productId) {
            $query = StockItem::where('shop_id', $shopId)
                ->where('product_id', $productId)
                ->where('status', 'in_stock')
                ->whereNotIn('id', $allocIds ?: ['00000000-0000-0000-0000-000000000000']);

            if ($variantId) {
                $query->where('variant_id', $variantId);
            }

            $more = $query->tap(fn ($q) => $this->earliestExpiryFirst($q))
                ->limit($need)
                ->lock('for update skip locked')
                ->pluck('id')
                ->all();

            $allocIds = array_merge($allocIds, $more);
        }

        $have = count($allocIds);

        if ($have < $qty) {
            $anyStock = StockItem::where('shop_id', $shopId)->where('product_id', $productId)->exists();

            if ($anyStock || $have > 0) {
                throw new \RuntimeException("Insufficient stock: {$qty} unit(s) requested, {$have} available");
            }
        }

        foreach ($allocIds as $allocId) {
            StockItem::where('id', $allocId)->update(['status' => 'sold', 'sale_id' => $sale->id]);

            SaleItemStockAllocation::create([
                'shop_id' => $shopId,
                'sale_id' => $sale->id,
                'sale_item_id' => $saleItem->id,
                'stock_item_id' => $allocId,
                'unit_cost' => $cogs,
            ]);

            InventoryMovement::create([
                'shop_id' => $shopId,
                'product_id' => $productId,
                'variant_id' => $variantId,
                'stock_item_id' => $allocId,
                'type' => 'out',
                'quantity' => 1,
                'reference_type' => 'sale',
                'reference_id' => $sale->id,
                'description' => 'Sale '.$invoiceNo,
            ]);
        }
    }

    private function postPayments(Sale $sale, string $shopId, string $invoiceNo, array $payments, float $customerPaid): void
    {
        if (count($payments) === 1 && $sale->change_amount > 0) {
            $pay = $payments[0];
            $acctId = $pay['account_id'];
            $desc = $pay['description'] ?? 'Sale Collection: '.$invoiceNo;

            // Account balance is kept in sync automatically by Transaction's
            // SyncsAccountBalance trait (port of the Postgres
            // trg_transactions_balance_sync trigger) -- no manual balance
            // update here.
            Transaction::create([
                'shop_id' => $shopId,
                'account_id' => $acctId,
                'type' => 'credit',
                'amount' => $customerPaid,
                'description' => $desc,
                'reference_type' => 'sale',
                'reference_id' => $sale->id,
                'date' => $sale->date,
            ]);

            return;
        }

        $sumPayments = 0.0;
        foreach ($payments as $pay) {
            $acctId = $pay['account_id'];
            $amt = (float) ($pay['amount'] ?? 0);

            if ($amt > 0) {
                Transaction::create([
                    'shop_id' => $shopId,
                    'account_id' => $acctId,
                    'type' => 'credit',
                    'amount' => $amt,
                    'description' => $pay['description'] ?? 'Sale Collection: '.$invoiceNo,
                    'reference_type' => 'sale',
                    'reference_id' => $sale->id,
                    'date' => $sale->date,
                ]);
                $sumPayments += $amt;
            }
        }

        if ($sumPayments > 0 && abs($sumPayments - $customerPaid) > 0.01) {
            throw new \RuntimeException("Mixed payment mismatch: Sum of payments ({$sumPayments}) != Tendered ({$customerPaid})");
        }
    }
}
