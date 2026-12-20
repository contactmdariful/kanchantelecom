<?php

namespace App\Services\Admin;

use App\Models\Shop;
use App\Models\UserActiveShop;
use App\Models\UserShopRole;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of create_first_shop(_name, _code, _phone, _email,
 * _address, _currency DEFAULT 'BDT', _timezone DEFAULT 'Asia/Dhaka').
 * Requires super_admin. Creates the shop, auto-grants the creating
 * super_admin an active shop_admin role in it (ON CONFLICT DO NOTHING -
 * a no-op if that row somehow already exists), and sets it as the
 * caller's active shop (ON CONFLICT (user_id) DO UPDATE - upsert, not
 * insert-only). Returns the full shops row, matching the original's
 * RETURNS shops.
 */
class CreateFirstShopService
{
    public function run(
        ?string $uid,
        string $name,
        string $code,
        ?string $phone,
        ?string $email,
        ?string $address,
        string $currency = 'BDT',
        string $timezone = 'Asia/Dhaka'
    ): Shop {
        if (! $uid) {
            abort(403, 'Not authenticated');
        }
        if (! Authz::isSuperAdmin($uid)) {
            abort(403, 'Only Super Admin can create shops');
        }

        return DB::transaction(function () use ($uid, $name, $code, $phone, $email, $address, $currency, $timezone) {
            $shop = Shop::create([
                'code' => $code,
                'name' => $name,
                'phone' => $phone,
                'email' => $email,
                'address' => $address,
                'currency' => $currency,
                'timezone' => $timezone,
                'created_by' => $uid,
            ]);

            if (! UserShopRole::where('user_id', $uid)->where('shop_id', $shop->id)->exists()) {
                UserShopRole::create([
                    'user_id' => $uid,
                    'shop_id' => $shop->id,
                    'role' => 'shop_admin',
                    'status' => 'active',
                ]);
            }

            UserActiveShop::updateOrCreate(
                ['user_id' => $uid],
                ['shop_id' => $shop->id, 'updated_at' => now()],
            );

            return $shop;
        });
    }
}
