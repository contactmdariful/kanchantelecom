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
        if (! $row) {
            return null;
        }

        $result = $row->toArray();

        // `pos_preferences` is cast `array` on the model, and PHP has no
        // native distinction between an empty array and an empty object -
        // json_decode('{}', true) and json_decode('[]', true) both yield
        // `[]`. toArray() therefore always serializes an empty JSON object
        // column back out as `[]`, not `{}`. The frontend's zod schema
        // (shopSettingsSchema.ts) requires `pos_preferences` to be a
        // record/object (z.record(...)), so for every shop whose
        // pos_preferences is empty (the default for every shop - there is
        // no UI to set it yet) this silently failed client-side validation
        // on every single Settings save, for every tab, with no visible
        // error (react-hook-form's handleSubmit has no onInvalid handler
        // here, so an invalid submission just does nothing - no network
        // call, no toast). Casting to an object here forces json_encode to
        // emit `{}` instead of `[]`, matching what the original Postgres
        // RPC always returned (native JSONB preserves the object/array
        // distinction) and what the frontend has always required.
        $result['pos_preferences'] = (object) ($result['pos_preferences'] ?? []);

        return $result;
    }
}
