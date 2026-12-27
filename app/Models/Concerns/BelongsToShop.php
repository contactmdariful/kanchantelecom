<?php

namespace App\Models\Concerns;

use App\Models\Scopes\ShopScope;
use App\Services\Authz;
use Illuminate\Support\Facades\Auth;

/**
 * Apply to every model whose table has a shop_id column. Adds the
 * ShopScope global scope (see that class for exact semantics) and
 * auto-fills shop_id on create from the authenticated user's active shop,
 * mirroring the "shop_id = current_shop_id()" half of the original
 * WITH CHECK clauses on INSERT policies.
 */
trait BelongsToShop
{
    public static function bootBelongsToShop(): void
    {
        static::addGlobalScope(new ShopScope);

        // "Who did it": the columns defaulted to auth.uid() in the original
        // database, so fill them when a service did not.
        static::creating(function ($model) {
            if (Auth::check() && empty($model->created_by) && in_array('created_by', $model->getFillable(), true)) {
                $model->created_by = Auth::id();
            }
        });

        static::creating(function ($model) {
            if (empty($model->shop_id) && Auth::check()) {
                $shopId = Authz::currentShopId(Auth::id());
                if ($shopId !== null) {
                    $model->shop_id = $shopId;
                }
            }
        });
    }

    public function scopeWithoutShopScope($query)
    {
        return $query->withoutGlobalScope(ShopScope::class);
    }
}
