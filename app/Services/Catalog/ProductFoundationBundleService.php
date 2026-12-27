<?php

namespace App\Services\Catalog;

use App\Models\UserShopRole;
use Illuminate\Support\Facades\DB;

/**
 * Performance-only addition (not a port of any original Supabase RPC).
 *
 * The frontend's useProductFoundation.ts exposes three independent
 * useQuery hooks - useShopCategories(shopId), useShopBrands(shopId) and
 * useUnits(shopId) - that every product-catalog screen (ProductFormDialog,
 * Sales.tsx, ShopBrandsPage, ShopCatalogManagers, ShopCategoriesPage,
 * ShopProductCatalog) fires together on mount to populate dropdowns and
 * filters. Each is a small, same-shop-scoped read against mostly-static
 * reference data, so three round trips to populate one form's dropdowns
 * is pure overhead. This bundles all three into a single request, exactly
 * mirroring the three original queries' columns/ordering/filters.
 *
 * Kept deliberately narrow in scope to just these three lookups - the
 * paginated/filterable useShopProducts() list query is NOT included here,
 * since its params vary per call and it is already a single RPC round
 * trip on its own (no fan-out to collapse).
 */
class ProductFoundationBundleService
{
    public function bundle(?string $callerId, string $shopId): array
    {
        // The owner working inside the shop (Open shop) has no role row there.
        if (! $callerId || (! \App\Services\Authz::isSuperAdmin($callerId) && ! UserShopRole::where('user_id', $callerId)->where('shop_id', $shopId)->exists())) {
            abort(403, 'Not authorized');
        }

        $categories = DB::table('categories')
            ->select('id', 'name', 'parent_id', 'display_order', 'status')
            ->where('shop_id', $shopId)
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();

        $brands = DB::table('brands')
            ->select('id', 'name', 'status')
            ->where('shop_id', $shopId)
            ->orderBy('name')
            ->get();

        // Original: .or(`is_builtin.eq.true,shop_id.eq.${shopId}`) -- builtin
        // units (shared across all shops) OR this shop's own custom units.
        $units = DB::table('units_of_measure')
            ->select('id', 'code', 'name', 'is_builtin', 'status', 'shop_id')
            ->where(function ($q) use ($shopId) {
                $q->where('is_builtin', true)->orWhere('shop_id', $shopId);
            })
            ->orderByDesc('is_builtin')
            ->orderBy('name')
            ->get();

        return [
            'categories' => $categories,
            'brands' => $brands,
            'units' => $units,
        ];
    }
}
