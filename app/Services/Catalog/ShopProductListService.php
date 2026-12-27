<?php

namespace App\Services\Catalog;

use App\Models\UserShopRole;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of list_shop_products(...). Note the original's
 * authorization check is deliberately narrower than most other RPCs
 * in this app: it only checks for the EXISTENCE of any
 * user_shop_roles row for (caller, shop) - no `status = 'active'`
 * filter and no super_admin bypass. Ported with the same raw check
 * rather than Authz::isShopMember(), which requires an active status
 * and would reject a caller this RPC's own original would allow.
 */
class ShopProductListService
{
    public function list(
        ?string $callerId,
        string $shopId,
        ?string $search,
        ?string $categoryId,
        ?string $brandId,
        ?string $productKind,
        ?string $status,
        ?bool $hasExpiry,
        int $limit = 50,
        int $offset = 0
    ): array {
        // The owner working inside the shop (Open shop) has no role row there.
        if (! $callerId || (! \App\Services\Authz::isSuperAdmin($callerId) && ! UserShopRole::where('user_id', $callerId)->where('shop_id', $shopId)->exists())) {
            abort(403, 'Not authorized');
        }

        $query = DB::table('products')->where('shop_id', $shopId);

        if ($search) {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhere('barcode', 'like', $like)
                    ->orWhere('product_code', 'like', $like);
            });
        }
        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }
        if ($brandId) {
            $query->where('brand_id', $brandId);
        }
        if ($productKind) {
            $query->where('product_kind', $productKind);
        }
        if ($status) {
            $query->where('status', $status);
        }
        if ($hasExpiry !== null) {
            $query->where(DB::raw('COALESCE(has_expiry, 0)'), $hasExpiry ? 1 : 0);
        }

        $totalCount = (clone $query)->count();

        $rows = $query
            ->orderByDesc('created_at')->orderBy('id')
            ->limit(max($limit, 0))
            ->offset(max($offset, 0))
            ->get();

        $categories = DB::table('categories')->pluck('name', 'id');
        $brands = DB::table('brands')->pluck('name', 'id');
        $units = DB::table('units_of_measure')->pluck('name', 'id');

        $out = [];
        foreach ($rows as $p) {
            $cover = DB::table('product_images')
                ->where('product_id', $p->id)
                ->where('is_cover', true)
                ->limit(1)
                ->value('storage_path');

            $out[] = [
                'id' => $p->id,
                'item_code' => $p->item_code,
                'product_code' => $p->product_code,
                'name' => $p->name,
                'short_name' => $p->short_name,
                'sku' => $p->sku,
                'barcode' => $p->barcode,
                'category_id' => $p->category_id,
                'category_name' => $p->category_id ? ($categories[$p->category_id] ?? null) : null,
                'brand_id' => $p->brand_id,
                'brand_name' => $p->brand_id ? ($brands[$p->brand_id] ?? null) : null,
                'unit_id' => $p->unit_id,
                'unit_name' => $p->unit_id ? ($units[$p->unit_id] ?? null) : null,
                'product_kind' => $p->product_kind,
                'status' => $p->status,
                'cost_price' => $p->cost_price,
                'purchase_price' => $p->purchase_price,
                'selling_price' => $p->selling_price,
                'min_selling_price' => $p->min_selling_price,
                'msrp' => $p->msrp,
                'vat_rate' => $p->vat_rate,
                'tax_mode' => $p->tax_mode,
                'track_stock' => (bool) $p->track_stock,
                'tracking_mode' => $p->tracking_mode,
                'warranty_enabled' => (bool) $p->warranty_enabled,
                'has_expiry' => (bool) ($p->has_expiry ?? false),
                'cover_image_path' => $cover,
                'total_count' => $totalCount,
            ];
        }

        return $out;
    }
}
