<?php

namespace App\Services\Auth;

use App\Models\GlobalRole;
use App\Models\Profile;
use App\Models\Shop;
use App\Models\User;
use App\Models\UserShopRole;
use App\Models\WelcomeEmail;
use App\Services\Authz;
use Illuminate\Support\Facades\Hash;

/**
 * Faithful port of the Supabase Edge Function `sign-in-with-identifier`
 * (supabase/functions/sign-in-with-identifier/index.ts). This is the
 * actual login flow the frontend's PortalLoginForm.tsx calls (via
 * `supabase.functions.invoke('sign-in-with-identifier', ...)`) - NOT
 * AuthController::login(), which is a plain email+password endpoint with
 * none of the portal/lifecycle/invitation checks below.
 *
 * Deliberately keeps the exact same generic error messages and status
 * codes as the original, since the frontend pattern-matches some of them
 * (see PortalLoginForm.tsx's `isBadCred` regex) and relies on others not
 * leaking account existence.
 */
class PortalLoginService
{
    public const MSG_INVALID_CREDS = 'Invalid email/mobile or password.';
    public const MSG_INVALID_MOBILE = 'Enter a valid email address or 11-digit mobile number.';
    public const MSG_SUSPENDED = 'Account suspended. Contact your Super Admin.';
    public const MSG_DISABLED = 'Account disabled.';
    public const MSG_INACTIVE = 'Your account is inactive. Contact an administrator.';
    public const MSG_NO_ACCESS = 'This account has no portal access. Contact an administrator.';
    public const MSG_WRONG_PORTAL_FOR_SHOP = 'This account belongs to a Shop. Please sign in from the Shop Portal.';
    public const MSG_WRONG_PORTAL_FOR_ORG = 'This account belongs to the Organization Portal. Please use the Organization Login.';

    /**
     * Mirror of the client-side BD phone normalizer (src/lib/phone.ts) /
     * the edge function's own copy of it.
     */
    public function normalizeBdPhone(?string $input): ?string
    {
        if (!$input) {
            return null;
        }
        $digits = preg_replace('/\D/', '', (string) $input);
        if ($digits === '') {
            return null;
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '01')) {
            return '88'.$digits;
        }
        if (strlen($digits) === 13 && str_starts_with($digits, '8801')) {
            return $digits;
        }
        if (strlen($digits) === 14 && str_starts_with($digits, '88801')) {
            return substr($digits, 1);
        }
        if (strlen($digits) === 10 && str_starts_with($digits, '1')) {
            return '880'.$digits;
        }

        return null;
    }

    /**
     * @return array{status: int, body: array}
     */
    public function attempt(string $identifier, string $password, string $portal): array
    {
        if ($portal !== 'admin' && $portal !== 'shop') {
            return ['status' => 400, 'body' => ['error' => 'Invalid portal']];
        }
        if (trim($identifier) === '') {
            return ['status' => 400, 'body' => ['error' => 'Enter your email or mobile number']];
        }
        if ($password === '') {
            return ['status' => 400, 'body' => ['error' => 'Password is required']];
        }

        $trimmed = trim($identifier);
        $isEmail = str_contains($trimmed, '@');
        $email = null;

        if ($isEmail) {
            $email = strtolower($trimmed);
        } else {
            $normalized = $this->normalizeBdPhone($trimmed);
            if ($normalized === null) {
                return ['status' => 400, 'body' => ['error' => self::MSG_INVALID_MOBILE]];
            }
            // Resolve mobile -> email. Suspension is intentionally NOT
            // checked here, same as the original - checking it before the
            // password grant would let an unauthenticated caller enumerate
            // which mobile numbers belong to suspended accounts.
            $profile = Profile::where('phone', $normalized)->first();
            if (!$profile || !$profile->email) {
                return ['status' => 401, 'body' => ['error' => self::MSG_INVALID_CREDS]];
            }
            $email = strtolower($profile->email);
        }

        $user = User::where('email', $email)->first();
        if (!$user || !Hash::check($password, $user->password)) {
            return ['status' => 401, 'body' => ['error' => self::MSG_INVALID_CREDS]];
        }

        $profile = Profile::where('user_id', $user->id)->first();
        $mustChangePassword = (bool) ($profile->must_change_password ?? false);
        $status = $profile->status ?? 'active';

        if ($status === 'suspended') {
            return ['status' => 403, 'body' => ['error' => self::MSG_SUSPENDED]];
        }
        if ($status === 'disabled') {
            return ['status' => 403, 'body' => ['error' => self::MSG_DISABLED]];
        }
        if ($status !== 'active' && $status !== 'pending') {
            return ['status' => 403, 'body' => ['error' => self::MSG_INACTIVE]];
        }

        // Shop lifecycle: block shop-only users whose every active shop
        // membership sits on a suspended shop. Org-role holders unaffected.
        $globalRoles = GlobalRole::where('user_id', $user->id)->pluck('role')->all();
        $hasOrgRole = count(array_intersect($globalRoles, Authz::ORG_ROLES)) > 0;

        $memberships = UserShopRole::where('user_id', $user->id)
            ->where('status', 'active')
            ->get(['shop_id']);
        $shopIds = $memberships->pluck('shop_id')->all();
        $shopStatuses = empty($shopIds)
            ? collect()
            : Shop::whereIn('id', $shopIds)->pluck('status', 'id');

        if (!$hasOrgRole && count($shopIds) > 0 && collect($shopIds)->every(
            fn ($sid) => ($shopStatuses->get($sid) ?? null) === 'suspended'
        )) {
            return ['status' => 403, 'body' => ['error' => 'All of your shops are currently suspended. Contact an administrator.']];
        }

        $isOrgUser = $hasOrgRole;
        $isShopUser = !$isOrgUser && count($shopIds) > 0;

        if (!$isOrgUser && !$isShopUser) {
            return ['status' => 403, 'body' => ['error' => self::MSG_NO_ACCESS]];
        }
        if ($portal === 'admin' && !$isOrgUser) {
            return ['status' => 403, 'body' => ['error' => self::MSG_WRONG_PORTAL_FOR_SHOP, 'portalMismatch' => 'shop']];
        }
        if ($portal === 'shop' && !$isShopUser) {
            return ['status' => 403, 'body' => ['error' => self::MSG_WRONG_PORTAL_FOR_ORG, 'portalMismatch' => 'admin']];
        }

        // Invitation expiry: a Shop Admin still on their temp password
        // cannot activate once the invitation window has passed.
        if ($mustChangePassword) {
            $invitation = WelcomeEmail::where('user_id', $user->id)
                ->orderByDesc('created_at')
                ->first();
            if ($invitation) {
                $expired = $invitation->expires_at && $invitation->expires_at->isPast();
                if ($invitation->status === 'cancelled') {
                    return ['status' => 403, 'body' => ['error' => 'This invitation was cancelled. Contact your Super Admin.']];
                }
                if ($expired || $invitation->status === 'expired') {
                    if ($invitation->status !== 'expired') {
                        WelcomeEmail::where('user_id', $user->id)->where('status', 'sent')
                            ->update(['status' => 'expired']);
                    }

                    return ['status' => 403, 'body' => ['error' => 'This invitation has expired. Ask your Super Admin to resend it.']];
                }
            }
        }

        // record_login(_user_id) - best-effort, never fails the sign-in.
        try {
            Profile::where('user_id', $user->id)->update(['last_login_at' => now()]);
        } catch (\Throwable) {
            // best-effort, matches the original's bare RPC call with no error handling
        }

        $token = $user->createToken('api')->plainTextToken;

        app(\App\Services\Activity\ActivityRecorder::class)->event($user->id, $isOrgUser ? null : ($shopIds[0] ?? null), 'auth', 'Signed in');

        return [
            'status' => 200,
            'body' => [
                // Sanctum tokens don't have a separate refresh token the
                // way GoTrue does; both fields carry the same bearer
                // token so the frontend's setSession({access_token,
                // refresh_token}) shape still works unchanged.
                'session' => ['access_token' => $token, 'refresh_token' => $token],
                'must_change_password' => $mustChangePassword,
            ],
        ];
    }
}
