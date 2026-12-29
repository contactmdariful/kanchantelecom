<?php

namespace App\Services\Party;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DueCollection;
use App\Models\Sale;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of the Postgres `get_customer_balance` / `list_customers_with_balance`
 * RPCs (SECURITY DEFINER functions in the original schema).
 */
class CustomerQueryService
{
    /**
     * Port of get_customer_balance(_customer_id uuid) RETURNS numeric:
     *   opening_balance + SUM(due_amount) of the customer's sales that are
     *   confirmed / partially_returned / returned.
     */
    public function balance(string $customerId): float
    {
        $customer = Customer::findOrFail($customerId);

        $dueSum = Sale::where('customer_id', $customerId)
            ->where('shop_id', $customer->shop_id)
            ->whereIn('status', ['confirmed', 'partially_returned', 'returned'])
            ->sum('due_amount');

        return (float) $customer->opening_balance + (float) $dueSum;
    }

    /**
     * Port of list_customers_with_balance(...): paginated customer list with
     * computed balance, group name, and last transaction (sale or due
     * collection) timestamp, is_system-pinned-first ordering.
     *
     * The original Postgres function is a SETOF-returning RPC: it returns a
     * flat list of rows, each carrying the same `total_count` window-count
     * value (the standard Postgres `COUNT(*) OVER()` pagination pattern).
     * The frontend (`useCustomersPaginated` in useCustomers.ts) is written
     * against that exact contract - `data` from `supabase.rpc(...)` IS the
     * array of rows, and `rows[0]?.total_count` reads the count off the
     * first row. Returning `['rows' => ..., 'total_count' => ...]` here
     * instead (a single wrapped object) breaks that contract: `data` then
     * arrives as a non-array object, so `list.reduce(...)` and any other
     * array method on the frontend throws "n.reduce is not a function" -
     * this is the exact bug reported on the Customers page.
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(
        ?string $uid,
        string $shopId,
        string $status = 'active',
        ?string $groupId = null,
        ?string $search = null,
        int $limit = 25,
        int $offset = 0,
    ): array {
        if (!Authz::isSuperAdmin($uid) && !Authz::isShopMember($uid, $shopId)) {
            abort(403, 'Not authorized');
        }

        $query = Customer::query()->where('shop_id', $shopId);

        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if ($groupId !== null) {
            $query->where('group_id', $groupId);
        }
        if ($search !== null && $search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('is_system', true)
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $totalCount = (clone $query)->count();

        $customers = $query->orderByDesc('is_system')->orderByDesc('created_at')->orderBy('id')
            ->skip($offset)->take($limit)->get();

        $groupNames = CustomerGroup::whereIn('id', $customers->pluck('group_id')->filter()->unique())
            ->pluck('name', 'id');

        $customerIds = $customers->pluck('id');

        $lastSaleAt = Sale::where('shop_id', $shopId)
            ->where('status', 'confirmed')
            ->whereIn('customer_id', $customerIds)
            ->selectRaw('customer_id, MAX(created_at) as last_at')
            ->groupBy('customer_id')
            ->pluck('last_at', 'customer_id');

        $lastCollectionAt = DueCollection::query()
            ->join('dues', 'dues.id', '=', 'due_collections.due_id')
            ->where('dues.shop_id', $shopId)
            ->whereIn('dues.customer_id', $customerIds)
            ->selectRaw('dues.customer_id as customer_id, MAX(due_collections.created_at) as last_at')
            ->groupBy('dues.customer_id')
            ->pluck('last_at', 'customer_id');

        $rows = $customers->map(function (Customer $c) use ($groupNames, $lastSaleAt, $lastCollectionAt, $totalCount) {
            $lastSale = $lastSaleAt->get($c->id);
            $lastColl = $lastCollectionAt->get($c->id);
            $lastTxnAt = collect([$lastSale, $lastColl])->filter()->max();

            return [
                'id' => $c->id,
                'name' => $c->name,
                'phone' => $c->phone,
                'email' => $c->email,
                'alt_phone' => $c->alt_phone,
                'whatsapp' => $c->whatsapp,
                'address' => $c->address,
                'nid' => $c->nid,
                'customer_type' => $c->customer_type,
                'notes' => $c->notes,
                'group_id' => $c->group_id,
                'group_name' => $c->group_id ? ($groupNames->get($c->group_id)) : null,
                'credit_limit' => $c->credit_limit,
                'opening_balance' => $c->opening_balance,
                'balance' => $this->balance($c->id),
                'status' => $c->status,
                'archived_at' => $c->archived_at,
                'created_at' => $c->created_at,
                'updated_at' => $c->updated_at,
                'is_system' => (bool) $c->is_system,
                'last_txn_at' => $lastTxnAt,
                'total_count' => $totalCount,
            ];
        })->values()->all();

        return $rows;
    }
}
