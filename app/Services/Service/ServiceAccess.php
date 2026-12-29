<?php

namespace App\Services\Service;

use App\Models\UserShopRole;
use App\Services\Authz;

/**
 * Who may do what in the servicing module.
 */
class ServiceAccess
{
    /** Take a device in, take money, hand it over. */
    public const DESK = ['shop_admin', 'manager', 'sales_staff', 'cashier'];

    /** See costs, profit and the report; cancel a job. */
    public const MANAGE = ['shop_admin', 'manager'];

    /**
     * True when the signed-in user is nothing but a technician here. Such a
     * login is shut out of everything except servicing.
     */
    public static function technicianOnly(?string $uid): bool
    {
        if (! $uid || Authz::isSuperAdmin($uid)) {
            return false;
        }

        $mine = UserShopRole::withoutGlobalScopes()->where('user_id', $uid)->where('status', 'active');
        if (! (clone $mine)->where('role', 'technician')->exists()) {
            return false;
        }

        $shopId = Authz::currentShopId($uid);
        if ($shopId !== null) {
            $mine->where('shop_id', $shopId);
        }
        $roles = $mine->pluck('role');

        return $roles->isNotEmpty() && $roles->every(fn ($r) => $r === 'technician');
    }
}
