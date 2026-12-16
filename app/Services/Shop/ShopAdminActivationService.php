<?php

namespace App\Services\Shop;

use App\Models\Profile;

/**
 * Faithful port of the `activate-shop-admin` edge function ("Step R3").
 * Called by the force-password-change page immediately after a shop
 * admin rotates their temporary password. Flips the CALLER's OWN
 * profiles.status from `pending` to `active`. Never grants roles, never
 * touches anyone else's account - a no-op (not an error) for any status
 * other than `pending`, so the page can call this unconditionally.
 */
class ShopAdminActivationService
{
    /** @return array{0:int,1:array} [status, body] */
    public function activate(?string $callerId): array
    {
        if (! $callerId) {
            return [401, ['error' => 'Unauthorized']];
        }

        $profile = Profile::where('user_id', $callerId)->first();
        if (! $profile) {
            return [404, ['error' => 'Profile not found']];
        }

        if ($profile->status !== 'pending') {
            return [200, ['ok' => true, 'status' => $profile->status, 'changed' => false]];
        }

        $profile->status = 'active';
        $profile->save();

        return [200, ['ok' => true, 'status' => 'active', 'changed' => true]];
    }
}
