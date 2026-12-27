<?php

namespace App\Models\Scopes;

use App\Services\Authz;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Laravel replacement for the shop_id = current_shop_id() half of Postgres
 * RLS (the half that is identical across almost every shop-owned table;
 * see shop_read_accounts/shop_read_sales/etc. in the original policies).
 *
 * Behavior:
 *  - No authenticated user (console, queue worker, unauthenticated request)
 *    -> scope is not applied, caller is trusted (mirrors how migrations/
 *       seeders/service-role Supabase access bypassed RLS).
 *  - Authenticated super admin outside a shop (Organization panel, no
 *       X-Shop-Id) -> scope is not applied; inside a shop the same
 *       restriction as for that shop's own users applies.
 *  - Authenticated ordinary user with a valid active shop -> rows are
 *       restricted to that shop_id.
 *  - Authenticated ordinary user with NO valid active shop -> query is
 *       forced to return zero rows (default-deny, matching RLS's behavior
 *       when current_shop_id() is null).
 *
 * The per-action role gates layered on top in the original policies
 * (e.g. only shop_admin/manager may delete a sale) are NOT part of this
 * scope -- those are ported as Laravel Policy classes per model in
 * Phase 3, next to the business logic they protect.
 */
class ShopScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $user = Auth::user();

        if (! $user) {
            return;
        }

        // A super admin is unrestricted in the Organization panel, but not
        // while working inside one shop.
        if (Authz::requestedShop($user->id) === null && Authz::isSuperAdmin($user->id)) {
            return;
        }

        $shopId = Authz::currentShopId($user->id);

        if ($shopId === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->getTable().'.shop_id', $shopId);
    }
}
