<?php

namespace App\Services\Audit;

use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of audit_ledger_vs_physical(_shop_id uuid) (found
 * missing from RpcDispatcher during the 2026-12-21 broader accounting
 * audit -- src/pages/SystemHealth.tsx calls it but no backend wired it up
 * at all, so this admin diagnostic page has been silently broken since the
 * Laravel cutover). Compares each product's running inventory_ledger
 * balance (SUM(quantity_in - quantity_out)) against its actual physical
 * stock_items count (COUNT WHERE status='in_stock') and returns only the
 * products where they disagree.
 *
 * The original embeds its authorization as a row-filtering WHERE clause
 * rather than an exception (`AND (is_shop_member(...) OR has_role(...,
 * 'super_admin'))`), which for an unauthorized caller silently returns an
 * empty result set instead of erroring -- reproduced exactly here rather
 * than "improved" into a thrown 403, since changing that would change this
 * page's behavior for a caller who isn't authorized in a way nothing asked
 * for.
 */
class LedgerVsPhysicalAuditService
{
    public function run(?string $uid, string $shopId): array
    {
        $authorized = Authz::isShopMember($uid, $shopId) || Authz::isSuperAdmin($uid);
        if (! $authorized) {
            return [];
        }

        $rows = DB::select(<<<'SQL'
            with l as (
                select product_id pid, sum(quantity_in - quantity_out) bal
                from inventory_ledger
                where shop_id = ?
                group by product_id
            ),
            s as (
                select product_id pid, count(*) phys
                from stock_items
                where shop_id = ? and status = 'in_stock'
                group by product_id
            )
            select p.id as product_id, p.name as product_name, l.bal as ledger_balance, s.phys as physical_units
            from l
            join s on s.pid = l.pid
            join products p on p.id = l.pid
            where l.bal <> s.phys
        SQL, [$shopId, $shopId]);

        return array_map(fn ($r) => [
            'product_id' => $r->product_id,
            'product_name' => $r->product_name,
            'ledger_balance' => (float) $r->ledger_balance,
            'physical_units' => (int) $r->physical_units,
        ], $rows);
    }
}
