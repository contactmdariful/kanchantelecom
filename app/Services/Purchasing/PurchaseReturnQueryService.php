<?php

namespace App\Services\Purchasing;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\PurchaseReturnReplacement;
use App\Models\ProductVariant;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful ports of 5 read-only Postgres RPCs around purchase returns:
 * pur_list_returns, pur_return_detail, pur_returnable_products,
 * pur_purchase_summary, pur_supplier_purchases.
 */
class PurchaseReturnQueryService
{
    /** pur_list_returns */
    public function listReturns(
        ?string $callerId,
        string $shopId,
        ?string $search,
        ?string $supplierId,
        ?string $from,
        ?string $to,
        int $limit = 50,
        int $offset = 0
    ): array {
        if (! $this->authorized($callerId, $shopId)) {
            return [];
        }

        $limit = max($limit, 1);
        $offset = max($offset, 0);

        $query = PurchaseReturn::query()
            ->join('suppliers', 'suppliers.id', '=', 'purchase_returns.supplier_id')
            ->leftJoin('purchases', 'purchases.id', '=', 'purchase_returns.purchase_id')
            ->where('purchase_returns.shop_id', $shopId)
            ->whereNull('purchase_returns.deleted_at');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where('purchase_returns.return_number', 'like', $like)
                    ->orWhere('suppliers.name', 'like', $like)
                    ->orWhere('purchases.invoice_no', 'like', $like);
            });
        }
        if ($supplierId) {
            $query->where('purchase_returns.supplier_id', $supplierId);
        }
        if ($from) {
            $query->whereRaw("DATE(CONVERT_TZ(COALESCE(purchase_returns.posted_at, purchase_returns.created_at), '+00:00', '+06:00')) >= ?", [$from]);
        }
        if ($to) {
            $query->whereRaw("DATE(CONVERT_TZ(COALESCE(purchase_returns.posted_at, purchase_returns.created_at), '+00:00', '+06:00')) <= ?", [$to]);
        }

        $totalCount = (clone $query)->count();

        $rows = $query
            ->orderByDesc('purchase_returns.created_at')->orderBy('purchase_returns.id')
            ->limit($limit)
            ->offset($offset)
            ->get([
                'purchase_returns.id', 'purchase_returns.return_number', 'purchase_returns.supplier_id',
                'suppliers.name as supplier_name', 'purchase_returns.purchase_id', 'purchases.invoice_no as purchase_invoice_no',
                'purchase_returns.reason', 'purchase_returns.status', 'purchase_returns.total_amount',
                'purchase_returns.settlement_type', 'purchase_returns.replacement_value', 'purchase_returns.net_adjustment',
                'purchase_returns.credit_applied', 'purchase_returns.cash_refund_amount', 'purchase_returns.created_by',
                'purchase_returns.created_at',
            ]);

        $out = [];
        foreach ($rows as $r) {
            $createdByName = 'System';
            if ($r->created_by) {
                $u = User::find($r->created_by);
                $createdByName = $u?->email ?? 'System';
            }
            $itemsCount = PurchaseReturnItem::where('return_id', $r->id)->count();

            $out[] = [
                'id' => $r->id,
                'return_number' => $r->return_number,
                'supplier_id' => $r->supplier_id,
                'supplier_name' => $r->supplier_name,
                'purchase_id' => $r->purchase_id,
                'purchase_invoice_no' => $r->purchase_invoice_no,
                'reason' => $r->reason,
                'status' => $r->status,
                'total_amount' => $r->total_amount,
                'settlement_type' => $r->settlement_type,
                'replacement_value' => $r->replacement_value,
                'net_adjustment' => $r->net_adjustment,
                'credit_applied' => $r->credit_applied,
                'cash_refund_amount' => $r->cash_refund_amount,
                'items_count' => $itemsCount,
                'created_by_name' => $createdByName,
                'created_at' => $r->created_at,
                'total_count' => $totalCount,
            ];
        }

        return $out;
    }

    /** pur_return_detail */
    public function returnDetail(?string $callerId, string $returnId): ?array
    {
        $r = PurchaseReturn::find($returnId);
        if (! $r) {
            return null;
        }
        if (! $callerId || ! (Authz::isSuperAdmin($callerId) || Authz::isShopMember($callerId, $r->shop_id))) {
            return null;
        }

        $supplier = Supplier::find($r->supplier_id);

        $items = PurchaseReturnItem::where('return_id', $r->id)->get();
        $itemRows = [];
        foreach ($items as $it) {
            $product = Product::find($it->product_id);
            $sourcePurchase = $it->source_purchase_id ? Purchase::find($it->source_purchase_id) : null;
            $itemRows[] = [
                'product_name' => $product?->name,
                'model' => $product?->model,
                'quantity' => $it->quantity,
                'unit_cost' => $it->unit_cost,
                'condition' => $it->condition,
                'source_invoice_no' => $sourcePurchase?->invoice_no,
            ];
        }
        usort($itemRows, fn ($a, $b) => strcmp((string) $a['product_name'], (string) $b['product_name']));

        $replacements = PurchaseReturnReplacement::where('return_id', $r->id)->get();
        $replRows = [];
        foreach ($replacements as $rp) {
            $product = Product::find($rp->product_id);
            $replRows[] = [
                'product_name' => $product?->name,
                'quantity' => $rp->quantity,
                'unit_cost' => $rp->unit_cost,
                'imei1' => $rp->imei1,
                'serial_number' => $rp->serial_number,
            ];
        }
        usort($replRows, fn ($a, $b) => strcmp((string) $a['product_name'], (string) $b['product_name']));

        return [
            'id' => $r->id,
            'return_number' => $r->return_number,
            'status' => $r->status,
            'settlement_type' => $r->settlement_type,
            'reason' => $r->reason,
            'notes' => $r->notes,
            'return_value' => $r->return_value,
            'replacement_value' => $r->replacement_value,
            'net_adjustment' => $r->net_adjustment,
            'credit_applied' => $r->credit_applied,
            'cash_refund_amount' => $r->cash_refund_amount,
            'created_at' => $r->created_at,
            'supplier_name' => $supplier?->name,
            'items' => $itemRows,
            'replacements' => $replRows,
        ];
    }

    /** pur_returnable_products */
    public function returnableProducts(?string $callerId, string $shopId, string $supplierId, ?string $search): array
    {
        if (! $this->authorized($callerId, $shopId)) {
            return [];
        }

        $tokens = null;
        $trimmed = trim((string) $search);
        if ($trimmed !== '') {
            $tokens = array_values(array_filter(preg_split('/[^a-z0-9]+/', strtolower($trimmed)), fn ($t) => $t !== ''));
            if (empty($tokens)) {
                $tokens = null;
            }
        }

        $purchasedRows = PurchaseItem::query()
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchases.shop_id', $shopId)
            ->where('purchases.supplier_id', $supplierId)
            ->where('purchases.status', '!=', 'cancelled')
            ->orderBy('purchases.date', 'desc')
            ->orderBy('purchases.created_at', 'desc')
            ->get(['purchase_items.product_id', 'purchase_items.quantity', 'purchase_items.unit_cost']);

        $purchased = []; // product_id => ['qty'=>, 'cost'=> (first seen, i.e. most recent since ordered desc)]
        foreach ($purchasedRows as $row) {
            $pid = $row->product_id;
            if (! isset($purchased[$pid])) {
                $purchased[$pid] = ['qty' => 0.0, 'cost' => (float) $row->unit_cost];
            }
            $purchased[$pid]['qty'] += (float) $row->quantity;
        }

        $returnedRows = PurchaseReturnItem::query()
            ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_items.return_id')
            ->where('purchase_returns.shop_id', $shopId)
            ->where('purchase_returns.supplier_id', $supplierId)
            ->where('purchase_returns.status', 'posted')
            ->whereNull('purchase_returns.deleted_at')
            ->get(['purchase_return_items.product_id', 'purchase_return_items.quantity']);
        $returned = [];
        foreach ($returnedRows as $row) {
            $returned[$row->product_id] = ($returned[$row->product_id] ?? 0.0) + (float) $row->quantity;
        }

        $inStockRows = StockItem::query()
            ->join('purchases', 'purchases.id', '=', 'stock_items.purchase_id')
            ->where('stock_items.shop_id', $shopId)
            ->where('stock_items.status', 'in_stock')
            ->where('purchases.supplier_id', $supplierId)
            ->where('purchases.shop_id', $shopId)
            ->get(['stock_items.product_id']);
        $inStock = [];
        foreach ($inStockRows as $row) {
            $inStock[$row->product_id] = ($inStock[$row->product_id] ?? 0) + 1;
        }

        $out = [];
        foreach ($purchased as $pid => $pu) {
            $product = Product::find($pid);
            if (! $product) {
                continue;
            }

            $returnedQty = $returned[$pid] ?? 0.0;
            $returnableQty = max($pu['qty'] - $returnedQty, 0.0);
            $inStockQty = $inStock[$pid] ?? 0;

            if (min($returnableQty, $inStockQty) <= 0) {
                continue;
            }

            if ($tokens !== null) {
                $variantBits = [];
                foreach (ProductVariant::where('product_id', $pid)->get() as $v) {
                    $variantBits[] = trim(($v->color ?? '').' '.($v->storage ?? ''));
                }
                $haystack = strtolower(preg_replace('/[^a-zA-Z0-9]+/', ' ', implode(' ', array_filter([
                    $product->name, $product->model, $product->sku, $product->barcode, $product->product_code,
                    implode(' ', $variantBits),
                ]))));
                $allTokensFound = true;
                foreach ($tokens as $tok) {
                    if (strpos($haystack, $tok) === false) {
                        $allTokensFound = false;
                        break;
                    }
                }
                if (! $allTokensFound) {
                    continue;
                }
            }

            $out[] = [
                'product_id' => $pid,
                'product_name' => $product->name,
                'model' => $product->model ?? '',
                'item_code' => $product->item_code,
                'track_type' => $product->track_type ?? 'none',
                'purchased_qty' => $pu['qty'],
                'returned_qty' => $returnedQty,
                'returnable_qty' => $returnableQty,
                'in_stock_qty' => $inStockQty,
                'last_unit_cost' => $pu['cost'],
            ];
        }

        usort($out, fn ($a, $b) => strcmp($a['product_name'], $b['product_name']));

        return array_slice($out, 0, 100);
    }

    /** pur_purchase_summary */
    public function purchaseSummary(?string $callerId, string $shopId, ?string $from, ?string $to): array
    {
        if (! $callerId || ! (Authz::isSuperAdmin($callerId) || Authz::isShopMember($callerId, $shopId))) {
            abort(403, 'permission denied');
        }

        $purchaseQuery = Purchase::where('shop_id', $shopId)->where('status', '!=', 'cancelled');
        if ($from) {
            $purchaseQuery->where('date', '>=', $from);
        }
        if ($to) {
            $purchaseQuery->where('date', '<=', $to);
        }
        $orderCount = (clone $purchaseQuery)->count();
        $purchaseAmount = (clone $purchaseQuery)->sum('total_amount');

        $returnQuery = PurchaseReturn::where('shop_id', $shopId)->where('status', 'posted')->whereNull('deleted_at');
        if ($from) {
            $returnQuery->whereRaw("DATE(CONVERT_TZ(COALESCE(posted_at, created_at), '+00:00', '+06:00')) >= ?", [$from]);
        }
        if ($to) {
            $returnQuery->whereRaw("DATE(CONVERT_TZ(COALESCE(posted_at, created_at), '+00:00', '+06:00')) <= ?", [$to]);
        }
        $returnCount = (clone $returnQuery)->count();
        $returnAmount = (clone $returnQuery)->sum('total_amount');

        return [
            'order_count' => $orderCount,
            'grn_count' => $orderCount,
            'return_count' => $returnCount,
            'purchase_amount' => (float) $purchaseAmount,
            'return_amount' => (float) $returnAmount,
            'net_purchase' => (float) $purchaseAmount - (float) $returnAmount,
        ];
    }

    /** pur_supplier_purchases */
    public function supplierPurchases(?string $callerId, string $shopId): array
    {
        if (! $callerId || ! (Authz::isSuperAdmin($callerId) || Authz::isShopMember($callerId, $shopId))) {
            abort(403, 'permission denied');
        }

        $suppliers = Supplier::where('shop_id', $shopId)->orderBy('name')->get();
        $balances = app(\App\Services\Party\SupplierQueryService::class);

        // Computed from the source rows (not the supplier_purchase_balances
        // cache, which due payments never update). Outstanding is the same
        // figure the rest of the app uses, so the columns add up:
        // opening + purchases - paid - return credit.
        $out = [];
        foreach ($suppliers as $s) {
            $purchases = \App\Models\Purchase::where('supplier_id', $s->id)->where('status', '!=', 'cancelled');
            $total = (float) (clone $purchases)->sum('total_amount');
            $due = (float) (clone $purchases)->sum('due_amount');
            $credit = (float) \App\Models\PurchaseReturn::where('supplier_id', $s->id)
                ->where('status', 'posted')->whereNull('deleted_at')->sum('credit_applied');
            $opening = (float) $s->opening_balance;
            $outstanding = $balances->balance($s->id);
            $out[] = [
                'supplier_id' => $s->id,
                'supplier_name' => $s->name,
                'opening_balance' => $opening,
                'purchase_total' => $total,
                'paid_amount' => round($opening + $total - $credit - $outstanding, 2),
                'return_credit' => $credit,
                'outstanding_amount' => $outstanding,
            ];
        }

        return $out;
    }

    private function authorized(?string $callerId, string $shopId): bool
    {
        if (! $callerId) {
            return false;
        }

        return Authz::isSuperAdmin($callerId) || Authz::isShopMember($callerId, $shopId);
    }
}
