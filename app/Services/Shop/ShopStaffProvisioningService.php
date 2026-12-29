<?php

namespace App\Services\Shop;

use App\Models\Profile;
use App\Models\Shop;
use App\Models\ShopRoleTemplate;
use App\Models\ShopStaffProfile;
use App\Models\User;
use App\Models\UserShopRole;
use App\Models\WelcomeEmail;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Faithful port of the `create-shop-staff` edge function ("Phase B1").
 * Caller must be Shop Admin for the target shop, or super_admin. Creates
 * the auth user + profile + user_shop_roles entry + shop_staff_profiles
 * row, queues a welcome_emails row (gated by WELCOME_EMAILS_ENABLED,
 * same as the original), and rolls back the created user on any failure
 * so a half-provisioned staff account is never left behind.
 */
class ShopStaffProvisioningService
{
    private const SHOP_ROLES = ['shop_admin', 'manager', 'cashier', 'sales_staff', 'inventory_staff', 'accountant', 'technician'];

    /** @return array{0:int,1:array} [status, body] */
    public function create(?string $callerId, string $shopId, array $u): array
    {
        if (! $callerId) {
            return [401, ['error' => 'Unauthorized']];
        }
        if ($shopId === '') {
            return [400, ['error' => 'shop_id is required']];
        }

        $isSuper = Authz::isSuperAdmin($callerId);
        if (! $isSuper && ! Authz::hasShopRole($callerId, $shopId, ['shop_admin'])) {
            return [403, ['error' => 'Forbidden: Shop Admin required']];
        }

        $fullName = trim((string) ($u['full_name'] ?? ''));
        $email = strtolower(trim((string) ($u['email'] ?? '')));
        $phone = $this->normPhone($u['phone'] ?? null);
        $password = (string) ($u['password'] ?? '');
        $role = trim((string) ($u['role'] ?? ''));
        $templateId = ! empty($u['template_id']) ? (string) $u['template_id'] : null;

        if ($fullName === '') {
            return [400, ['error' => 'Full name is required', 'field' => 'user.full_name']];
        }
        if ($email === '') {
            return [400, ['error' => 'Email is required', 'field' => 'user.email']];
        }
        if (! $phone) {
            return [400, ['error' => 'Mobile number is required', 'field' => 'user.phone']];
        }
        if (strlen($password) < 8) {
            return [400, ['error' => 'Temporary password must be at least 8 characters', 'field' => 'user.password']];
        }
        if (! in_array($role, self::SHOP_ROLES, true)) {
            return [400, ['error' => 'Invalid shop role', 'field' => 'user.role']];
        }

        if ($templateId) {
            $tpl = ShopRoleTemplate::find($templateId);
            if (! $tpl || (string) $tpl->shop_id !== $shopId) {
                return [400, ['error' => 'Role template does not belong to this shop', 'field' => 'user.template_id']];
            }
        }

        if (Profile::where('email', $email)->exists()) {
            return [409, ['error' => 'A user with this email already exists', 'field' => 'user.email']];
        }
        if (Profile::where('phone', $phone)->exists()) {
            return [409, ['error' => 'A user with this mobile number already exists', 'field' => 'user.phone']];
        }

        $shop = Shop::find($shopId);
        if (! $shop) {
            return [404, ['error' => 'Shop not found']];
        }
        if ($shop->status !== 'active') {
            return [400, ['error' => 'Shop is not active; cannot add staff']];
        }

        try {
            $result = DB::transaction(function () use ($fullName, $email, $phone, $password, $role, $templateId, $shopId, $shop, $u, $callerId) {
                $newUser = User::create([
                    'name' => $fullName,
                    'email' => $email,
                    'password' => Hash::make($password),
                ]);

                Profile::create([
                    'user_id' => $newUser->id,
                    'full_name' => $fullName,
                    'email' => $email,
                    'phone' => $phone,
                    'status' => 'active',
                    'must_change_password' => true,
                ]);

                UserShopRole::create([
                    'user_id' => $newUser->id,
                    'shop_id' => $shopId,
                    'role' => $role,
                    'status' => 'active',
                    'template_id' => $templateId,
                ]);

                ShopStaffProfile::create([
                    'shop_id' => $shopId,
                    'user_id' => $newUser->id,
                    'employee_code' => $u['employee_code'] ?? null,
                    'department' => $u['department'] ?? null,
                    'designation' => $u['designation'] ?? null,
                    'join_date' => $u['join_date'] ?? null,
                    'notes' => $u['notes'] ?? null,
                    'status' => 'active',
                    'created_by' => $callerId,
                ]);

                if (filter_var(env('WELCOME_EMAILS_ENABLED', false), FILTER_VALIDATE_BOOLEAN)) {
                    WelcomeEmail::create([
                        'shop_id' => $shopId,
                        'user_id' => $newUser->id,
                        'recipient_email' => $email,
                        'recipient_name' => $fullName,
                        'shop_name' => $shop->name,
                        'login_url' => '/shop/login',
                        'temp_password' => $password,
                        'status' => 'pending',
                        'expires_at' => now()->addDays(7),
                    ]);
                }

                return $newUser;
            });

            return [200, [
                'user' => ['user_id' => $result->id, 'email' => $email, 'full_name' => $fullName, 'role' => $role, 'shop_id' => $shopId],
                'temp_password' => $password,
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
