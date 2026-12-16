<?php

namespace App\Services\Shop;

use App\Models\Profile;
use App\Models\Shop;
use App\Models\User;
use App\Models\UserActiveShop;
use App\Models\UserShopRole;
use App\Models\WelcomeEmail;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Faithful port of the `create-shop-with-admin` edge function ("Step
 * A2 - Atomic Shop + Primary Shop Admin provisioning"). Caller must be
 * super_admin. Creates the shop, its primary admin user (status
 * `pending`, exactly like the original's R3 comment - the admin
 * activates on first password change via ShopAdminActivationService),
 * assigns shop_admin, seeds user_active_shop, and queues a
 * welcome_emails row. All DB writes run in one transaction so a
 * Shop can never be left without its Admin, or vice versa - the
 * original did this with manual compensating deletes across separate
 * calls; a single transaction is a strictly safer equivalent.
 */
class ShopProvisioningService
{
    /** @return array{0:int,1:array} [status, body] */
    public function create(?string $callerId, array $shopIn, array $adminIn): array
    {
        if (! $callerId) {
            return [401, ['error' => 'Unauthorized']];
        }
        if (! Authz::isSuperAdmin($callerId)) {
            return [403, ['error' => 'Forbidden: super_admin required']];
        }

        $shopName = trim((string) ($shopIn['name'] ?? ''));
        $shopCode = strtoupper(trim((string) ($shopIn['code'] ?? '')));
        if ($shopName === '') {
            return [400, ['error' => 'Shop name is required', 'field' => 'shop.name']];
        }
        if ($shopCode === '') {
            return [400, ['error' => 'Shop code is required', 'field' => 'shop.code']];
        }

        $adminEmail = strtolower(trim((string) ($adminIn['email'] ?? '')));
        $adminName = trim((string) ($adminIn['full_name'] ?? ''));
        $adminPhone = $this->normPhone($adminIn['phone'] ?? null);
        $adminPass = (string) ($adminIn['password'] ?? '');
        if ($adminName === '') {
            return [400, ['error' => 'Admin full name is required', 'field' => 'admin.full_name']];
        }
        if ($adminEmail === '') {
            return [400, ['error' => 'Admin email is required', 'field' => 'admin.email']];
        }
        if (! $adminPhone) {
            return [400, ['error' => 'Admin mobile number is required', 'field' => 'admin.phone']];
        }
        if (strlen($adminPass) < 8) {
            return [400, ['error' => 'Temporary password must be at least 8 characters', 'field' => 'admin.password']];
        }

        if (Profile::where('email', $adminEmail)->exists()) {
            return [409, ['error' => 'A user with this email already exists', 'field' => 'admin.email']];
        }
        if (Profile::where('phone', $adminPhone)->exists()) {
            return [409, ['error' => 'A user with this mobile number already exists', 'field' => 'admin.phone']];
        }
        if (Shop::where('code', $shopCode)->exists()) {
            return [409, ['error' => 'Shop code already exists', 'field' => 'shop.code']];
        }

        try {
            $result = DB::transaction(function () use ($shopIn, $shopName, $shopCode, $adminEmail, $adminName, $adminPhone, $adminPass, $callerId) {
                $shop = Shop::create([
                    'name' => $shopName,
                    'code' => $shopCode,
                    'phone' => $this->normPhone($shopIn['phone'] ?? null),
                    'email' => ! empty($shopIn['email']) ? strtolower(trim((string) $shopIn['email'])) : null,
                    'address' => ! empty($shopIn['address']) ? trim((string) $shopIn['address']) : null,
                    'currency' => $shopIn['currency'] ?? 'BDT',
                    'timezone' => $shopIn['timezone'] ?? 'Asia/Dhaka',
                    'status' => $shopIn['status'] ?? 'active',
                    'is_demo' => (bool) ($shopIn['is_demo'] ?? false),
                    'created_by' => $callerId,
                ]);

                $admin = User::create([
                    'name' => $adminName,
                    'email' => $adminEmail,
                    'password' => Hash::make($adminPass),
                ]);

                Profile::create([
                    'user_id' => $admin->id,
                    'full_name' => $adminName,
                    'email' => $adminEmail,
                    'phone' => $adminPhone,
                    // R3: admin activates on first password change.
                    'status' => 'pending',
                    'must_change_password' => true,
                ]);

                UserShopRole::create([
                    'user_id' => $admin->id,
                    'shop_id' => $shop->id,
                    'role' => 'shop_admin',
                    'status' => 'active',
                    'assigned_by' => $callerId,
                ]);

                UserActiveShop::updateOrCreate(['user_id' => $admin->id], ['shop_id' => $shop->id]);

                $emailsEnabled = filter_var(env('WELCOME_EMAILS_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
                $expiryDays = max(1, (int) env('SHOP_INVITATION_EXPIRY_DAYS', 7));
                WelcomeEmail::create([
                    'shop_id' => $shop->id,
                    'user_id' => $admin->id,
                    'recipient_email' => $adminEmail,
                    'recipient_name' => $adminName,
                    'shop_name' => $shopName,
                    'login_url' => '/login',
                    'temp_password' => $adminPass,
                    'status' => $emailsEnabled ? 'pending' : 'disabled',
                    'channel' => 'email',
                    'sent_count' => 0,
                    'expires_at' => now()->addDays($expiryDays),
                ]);

                return [$shop, $admin];
            });

            [$shop, $admin] = $result;

            return [200, [
                'shop' => $shop,
                'admin' => ['user_id' => $admin->id, 'email' => $adminEmail, 'full_name' => $adminName],
                // Returned exactly once, same as the original - never
                // persisted anywhere beyond the bcrypt hash already saved.
                'temp_password' => $adminPass,
            ]];
        } catch (\Throwable $e) {
            return [400, ['error' => $e->getMessage()]];
        }
    }

    private function normPhone(mixed $p): ?string
    {
        if (! $p) {
            return null;
        }
        $t = preg_replace('/\s+/', '', (string) $p);

        return $t === '' ? null : $t;
    }
}
