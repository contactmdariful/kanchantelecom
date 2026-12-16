<?php

namespace App\Services\Admin;

use App\Models\GlobalRole;
use App\Models\Profile;
use App\Models\ShopRoleTemplate;
use App\Models\UserShopRole;
use App\Services\Authz;

/**
 * Faithful port of three read-only Postgres RPCs: list_organization_users,
 * list_shop_role_templates, list_shop_staff. All three are STABLE
 * SECURITY DEFINER functions that silently RETURN (empty result, not an
 * error) when the caller is unauthenticated or unauthorized - preserved
 * exactly, rather than throwing a 403, since that's what distinguishes
 * them from the archive/restore RPCs above.
 */
class StaffDirectoryService
{
    public function listOrganizationUsers(?string $callerId): array
    {
        if (! $callerId || ! array_intersect(
            GlobalRole::where('user_id', $callerId)->pluck('role')->all(),
            Authz::ORG_ROLES
        )) {
            return [];
        }

        $orgUserIds = GlobalRole::whereIn('role', Authz::ORG_ROLES)->distinct()->pluck('user_id');

        return Profile::whereIn('user_id', $orgUserIds)
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function (Profile $p) {
                $roles = GlobalRole::where('user_id', $p->user_id)->orderBy('role')->pluck('role')->all();

                return [
                    'user_id' => $p->user_id,
                    'full_name' => $p->full_name,
                    'email' => $p->email,
                    'phone' => $p->phone,
                    'status' => $p->status,
                    'must_change_password' => (bool) $p->must_change_password,
                    'roles' => array_values($roles),
                    'created_at' => $p->created_at,
                ];
            })
            ->all();
    }

    public function listShopRoleTemplates(?string $callerId, string $shopId): array
    {
        if (! $callerId || (! Authz::isSuperAdmin($callerId) && ! Authz::hasShopRole($callerId, $shopId, ['shop_admin']))) {
            return [];
        }

        return ShopRoleTemplate::where('shop_id', $shopId)
            ->orderBy('is_system', 'desc')
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'description', 'base_role', 'capabilities', 'is_system', 'created_at', 'updated_at'])
            ->toArray();
    }

    public function listShopStaff(?string $callerId, string $shopId): array
    {
        if (! $callerId || (! Authz::isSuperAdmin($callerId) && ! Authz::hasShopRole($callerId, $shopId, ['shop_admin']))) {
            return [];
        }

        return UserShopRole::where('shop_id', $shopId)
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function (UserShopRole $usr) {
                $profile = Profile::where('user_id', $usr->user_id)->first();
                $staffProfile = \App\Models\ShopStaffProfile::where('shop_id', $usr->shop_id)->where('user_id', $usr->user_id)->first();
                $template = $usr->template_id ? ShopRoleTemplate::find($usr->template_id) : null;

                return [
                    'user_id' => $usr->user_id,
                    'full_name' => $profile?->full_name,
                    'email' => $profile?->email,
                    'phone' => $profile?->phone,
                    'profile_status' => $profile?->status,
                    'must_change_password' => (bool) $profile?->must_change_password,
                    'role' => $usr->role,
                    'membership_status' => $usr->status,
                    'template_id' => $usr->template_id,
                    'template_name' => $template?->name,
                    'employee_code' => $staffProfile?->employee_code,
                    'department' => $staffProfile?->department,
                    'designation' => $staffProfile?->designation,
                    'join_date' => $staffProfile?->join_date,
                    'termination_date' => $staffProfile?->termination_date,
                    'staff_status' => $staffProfile?->status ?? $usr->status,
                    'notes' => $staffProfile?->notes,
                    'last_login_at' => $profile?->last_login_at,
                    'password_changed_at' => $profile?->password_changed_at,
                    'created_at' => $usr->created_at,
                ];
            })
            ->all();
    }
}
