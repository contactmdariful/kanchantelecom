<?php

namespace App\Services\Shop;

use App\Models\ShopSetting;
use App\Services\Authz;

/**
 * Faithful port of the Postgres `get_shop_settings(_shop_id uuid)` RPC.
 */
class ShopSettingsService
{
    public function get(?string $uid, string $shopId): ?array
    {
        if (!Authz::isSuperAdmin($uid) && !Authz::isShopMember($uid, $shopId)) {
            abort(403, 'forbidden');
        }

        $row = ShopSetting::where('shop_id', $shopId)->first();

        return $row ? $row->toArray() : null;
    }
}
