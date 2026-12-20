<?php

namespace App\Services\Inventory;

use App\Models\InventoryDriftAlert;
use App\Services\Authz;

/**
 * Faithful port of resolve_drift_alert(_alert_id, _note). Authorization:
 * super_admin, OR (is_admin_or_super AND the alert's shop_id equals the
 * caller's current active shop) - a shop_admin/manager may resolve an
 * alert only for their own active shop, never another shop's, even if
 * they hold that role generically.
 *
 * `WHERE id = _alert_id AND resolved_at IS NULL` in the original means
 * resolving an already-resolved alert is a silent no-op (0 rows
 * affected, no error) - reproduced here by simply not updating when the
 * alert is already resolved, rather than throwing.
 */
class ResolveDriftAlertService
{
    public function run(?string $uid, string $alertId, ?string $note): void
    {
        $alert = InventoryDriftAlert::withoutShopScope()->find($alertId);
        if ($alert === null) {
            abort(404, 'Alert not found');
        }

        $activeShopId = Authz::currentShopId($uid);
        $allowed = Authz::isSuperAdmin($uid)
            || (Authz::isAdminOrSuper($uid) && $alert->shop_id === $activeShopId);

        if (! $allowed) {
            abort(403, 'Not allowed');
        }

        if ($alert->resolved_at !== null) {
            return;
        }

        $alert->update([
            'resolved_at' => now(),
            'resolved_by' => $uid,
            'resolve_note' => $note ?? 'resolved by admin',
            'updated_at' => now(),
        ]);
    }
}
