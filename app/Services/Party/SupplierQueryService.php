<?php

namespace App\Services\Party;

use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Models\SupplierPayment;
use App\Services\Authz;

/**
 * Faithful port of the Postgres `get_supplier_balance` / `list_suppliers_with_balance`
 * RPCs. Ported against the newer 8-arg overload (with _sort_by/_sort_dir),
 * since that's the one the current frontend's `.rpc('list_suppliers_with_balance', ...)`
 * call sites actually pass sort params to.
 */
class SupplierQueryService
{
    /**
     * Port of get_supplier_balance(_supplier_id uuid) RETURNS numeric.
     *
     * purchases.due_amount is already net of every supplier payment applied
     * to that purchase, so payments must NOT be subtracted a second time
     * here. Only unapplied payments (no purchase link, or linked to a
     * cancelled purchase) still reduce the supplier's outstanding payable.
     * Posted, non-deleted purchase returns reduce it by their credit_applied.
     */
    public function balance(string $supplierId): float
    {
        $supplier = Supplier::findOrFail($supplierId);

        $dueSum = Purchase::where('supplier_id', $supplierId)
            ->where('status', '!=', 'cancelled')
            ->sum('due_amount');

        $unappliedPayments = SupplierPayment::where('supplier_payments.supplier_id', $supplierId)
            ->leftJoin('purchases', 'purchases.id', '=', 'supplier_payments.purchase_id')
            ->where(function ($q) {
                $q->whereNull('purchases.id')->orWhere('purchases.status', 'cancelled');
            })
            ->sum('supplier_payments.amount');

        $returnCredits = PurchaseReturn::where('supplier_id', $supplierId)
            ->where('status', 'posted')
            ->whereNull('deleted_at')
            ->sum('credit_applied');

        return (float) $supplier->opening_balance
            + (float) $dueSum
            - (float) $unappliedPayments
            - (float) $returnCredits;
    }

    /**
     * The original Postgres function is a SETOF-returning RPC: a flat list
     * of rows, each carrying the same `total_count` window-count value
     * (the standard Postgres `COUNT(*) OVER()` pagination pattern). The
     * frontend (`useSuppliers.ts`) is written against that exact contract -
     * `data` from `supabase.rpc(...)` IS the array of rows, and
     * `rows[0]?.total_count` reads the count off the first row. Returning
     * a wrapped `['rows' => ..., 'total_count' => ...]` object here breaks
     * that contract (same bug class as the one found and fixed in
     * CustomerQueryService::list() - "n.reduce is not a function" on the
     * Suppliers page).
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(
        ?string $uid,
        string $shopId,
        string $status = 'active',
        ?string $categoryId = null,
        ?string $search = null,
        int $limit = 25,
        int $offset = 0,
        string $sortBy = 'created_at',
        string $sortDir = 'desc',
    ): array {
        if (!Authz::isSuperAdmin($uid) && !Authz::isShopMember($uid, $shopId)) {
            abort(403, 'Not authorized');
        }

        $sortBy = strtolower($sortBy ?: 'created_at');
        if (!in_array($sortBy, ['name', 'company_name', 'opening_balance', 'balance', 'created_at'], true)) {
            $sortBy = 'created_at';
        }
        $sortDir = strtoupper($sortDir ?: 'DESC');
        if (!in_array($sortDir, ['ASC', 'DESC'], true)) {
            $sortDir = 'DESC';
        }

        $query = Supplier::query()->where('shop_id', $shopId);

        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if ($categoryId !== null) {
            $query->where('category_id', $categoryId);
        }
        if ($search !== null && $search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('opening_balance', 'like', "%{$search}%");
            });
        }

        $totalCount = (clone $query)->count();

        // IMPORTANT: fetch every matching row (no SQL limit/offset here) because
        // `balance` is computed per-row, not a column — pagination must happen
        // AFTER sorting-by-balance, exactly like the original Postgres function's
        // CTE (which computes balance_val in the CTE, then ORDERs, then LIMITs).
        // Paginating in SQL before computing/sorting would return the wrong
        // page whenever the sort column is `balance`.
        $suppliers = $query->get();

        $categoryNames = SupplierCategory::whereIn('id', $suppliers->pluck('category_id')->filter()->unique())
            ->pluck('name', 'id');

        $rows = $suppliers->map(fn (Supplier $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'phone' => $s->phone,
            'email' => $s->email,
            'company_name' => $s->company_name,
            'address' => $s->address,
            'product_type' => $s->product_type,
            'notes' => $s->notes,
            'category_id' => $s->category_id,
            'category_name' => $s->category_id ? $categoryNames->get($s->category_id) : null,
            'payment_terms' => $s->payment_terms,
            'payment_terms_days' => $s->payment_terms_days,
            'opening_balance' => $s->opening_balance,
            'balance' => $this->balance($s->id),
            'status' => $s->status,
            'archived_at' => $s->archived_at,
            'created_at' => $s->created_at,
            'updated_at' => $s->updated_at,
            'total_count' => $totalCount,
        ])->values();

        // Sort in PHP (balance is computed, not a column we can ORDER BY in SQL
        // without a subquery per row — the original does it via a CTE column).
        $sorted = $rows->sort(function ($a, $b) use ($sortBy, $sortDir) {
            $av = $a[$sortBy];
            $bv = $b[$sortBy];
            if ($av === $bv) {
                return 0;
            }
            if ($av === null) {
                return 1;
            }
            if ($bv === null) {
                return -1;
            }
            $cmp = $av <=> $bv;

            return $sortDir === 'ASC' ? $cmp : -$cmp;
        })->values();

        $paged = $sorted->slice($offset, $limit)->values()->all();

        return $paged;
    }
}
