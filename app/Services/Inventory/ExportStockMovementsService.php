<?php

namespace App\Services\Inventory;

use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of export_stock_movements(p_shop_id, p_from, p_to,
 * p_cause, p_limit). Authorization: super_admin OR has_shop_role(uid,
 * p_shop_id, ['shop_admin','manager']) - NOT scoped to the caller's own
 * active shop, matching the original exactly (it checks the role against
 * the EXPLICIT p_shop_id argument, so a shop_admin/manager of a
 * DIFFERENT shop than their currently active one, as long as they hold
 * that role in p_shop_id, may still call this for p_shop_id).
 *
 * Read-only, no active-shop requirement. Built on raw DB::table() calls
 * (not Eloquent) to sidestep ShopScope entirely, since the shop being
 * queried need not be the caller's active shop. `cause` reproduces the
 * original's COALESCE(NULLIF(reference_type,''), <ILIKE-based guess from
 * movement_type>) derivation in PHP after the row is fetched, rather
 * than in SQL, since it's simpler to express the CASE/ILIKE chain that
 * way and the result is identical. p_limit is clamped to [1, 20000]
 * exactly like the original's LEAST(GREATEST(p_limit, 1), 20000).
 */
class ExportStockMovementsService
{
    public function run(?string $uid, string $shopId, ?string $from, ?string $to, ?string $cause, ?int $limit): array
    {
        if (! (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $shopId, ['shop_admin', 'manager']))) {
            abort(403, 'not_authorized');
        }

        $effectiveLimit = min(max($limit ?? 5000, 1), 20000);

        $query = DB::table('stock_movements as sm')
            ->leftJoin('products as p', 'p.id', '=', 'sm.product_id')
            ->leftJoin('stock_items as si', 'si.id', '=', 'sm.stock_item_id')
            ->leftJoin('profiles as pr', 'pr.user_id', '=', 'sm.created_by')
            ->where('sm.shop_id', $shopId);

        if ($from !== null) {
            $query->where('sm.created_at', '>=', $from);
        }
        if ($to !== null) {
            $query->where('sm.created_at', '<', $to);
        }
        if ($cause !== null) {
            $query->where(function ($q) use ($cause) {
                $q->where('sm.reference_type', $cause)
                    ->orWhere('sm.movement_type', 'like', '%' . $cause . '%');
            });
        }

        $rows = $query->orderByDesc('sm.created_at')
            ->limit($effectiveLimit)
            ->select([
                'sm.id', 'sm.created_at', 'sm.movement_type',
                'sm.reference_type', 'sm.quantity', 'sm.product_id',
                'p.name as product_name', 'p.product_code',
                'sm.stock_item_id', 'si.serial_number', 'si.imei1',
                'sm.reference_id', 'sm.note', 'sm.created_by',
                'pr.full_name as actor_name', 'pr.email as actor_email',
            ])
            ->get();

        return $rows->map(function ($row) {
            $cause = $row->reference_type !== null && $row->reference_type !== ''
                ? $row->reference_type
                : $this->guessCause($row->movement_type);

            return [
                'id' => $row->id,
                'created_at' => $row->created_at,
                'movement_type' => $row->movement_type,
                'cause' => $cause,
                'quantity' => $row->quantity,
                'product_id' => $row->product_id,
                'product_name' => $row->product_name,
                'product_code' => $row->product_code,
                'stock_item_id' => $row->stock_item_id,
                'serial_number' => $row->serial_number,
                'imei1' => $row->imei1,
                'reference_type' => $row->reference_type,
                'reference_id' => $row->reference_id,
                'note' => $row->note,
                'created_by' => $row->created_by,
                'actor_name' => $row->actor_name,
                'actor_email' => $row->actor_email,
            ];
        })->all();
    }

    private function guessCause(?string $movementType): string
    {
        $mt = (string) $movementType;
        $lower = mb_strtolower($mt);

        return match (true) {
            str_contains($lower, 'purchase') => 'purchase',
            str_contains($lower, 'sale') => 'sale',
            str_contains($lower, 'return') => 'return',
            str_contains($lower, 'damage') => 'damage',
            str_contains($lower, 'exchange') => 'exchange',
            str_contains($lower, 'adjust') => 'adjustment',
            default => $mt,
        };
    }
}
