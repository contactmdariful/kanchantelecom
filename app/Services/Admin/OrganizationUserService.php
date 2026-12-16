<?php

namespace App\Services\Admin;

use App\Models\GlobalRole;
use App\Models\Profile;
use App\Services\Authz;

/**
 * Faithful port of the `manage-organization-user` edge function ("Step
 * A3 - Edit / suspend / reactivate a Head Office user"). Caller must be
 * super_admin. Cannot target self, cannot target a super_admin, target
 * must already hold one of Authz::ORG_ROLES.
 */
class OrganizationUserService
{
    /** @return array{0:int,1:array} [status, body] */
    public function manage(?string $callerId, string $action, string $targetId, array $patch): array
    {
        if (! $callerId) {
            return [401, ['error' => 'Unauthorized']];
        }
        if (! Authz::isSuperAdmin($callerId)) {
            return [403, ['error' => 'Forbidden: super_admin required']];
        }
        if ($targetId === '') {
            return [400, ['error' => 'user_id is required']];
        }
        if ($targetId === $callerId) {
            return [400, ['error' => 'Cannot modify your own account']];
        }

        $targetRoles = GlobalRole::where('user_id', $targetId)->pluck('role')->all();
        if (in_array('super_admin', $targetRoles, true)) {
            return [403, ['error' => 'Cannot modify a super_admin account']];
        }
        if (! array_intersect($targetRoles, Authz::ORG_ROLES)) {
            return [400, ['error' => 'Target is not an organization user']];
        }

        if (in_array($action, ['suspend', 'reactivate'], true)) {
            $status = $action === 'suspend' ? 'suspended' : 'active';
            Profile::where('user_id', $targetId)->update(['status' => $status, 'updated_at' => now()]);

            return [200, ['ok' => true, 'status' => $status]];
        }

        if ($action === 'update') {
            $update = ['updated_at' => now()];
            if (is_string($patch['full_name'] ?? null) && trim($patch['full_name']) !== '') {
                $update['full_name'] = trim($patch['full_name']);
            }
            if (array_key_exists('phone', $patch)) {
                $p = $patch['phone'];
                $normalized = $p === null ? null : (trim((string) $p) === '' ? null : preg_replace('/\s+/', '', (string) $p));
                $update['phone'] = $normalized;
            }
            if (count($update) > 1) {
                Profile::where('user_id', $targetId)->update($update);
            }

            if (is_string($patch['role'] ?? null) && $patch['role'] !== '') {
                if (! in_array($patch['role'], Authz::ORG_ROLES, true)) {
                    return [400, ['error' => 'Invalid organization role']];
                }
                GlobalRole::where('user_id', $targetId)->whereIn('role', Authz::ORG_ROLES)->delete();
                GlobalRole::create(['user_id' => $targetId, 'role' => $patch['role']]);
            }

            return [200, ['ok' => true]];
        }

        return [400, ['error' => 'Unknown action']];
    }
}
