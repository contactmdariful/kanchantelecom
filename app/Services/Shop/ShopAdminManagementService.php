<?php

namespace App\Services\Shop;

use App\Models\Profile;
use App\Models\User;
use App\Models\UserShopRole;
use App\Models\WelcomeEmail;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Ports of the Super Admin only edge functions send-shop-invitation,
 * cancel-shop-invitation, reset-shop-admin-password and
 * manage-shop-admin-lifecycle. No mail provider is wired (same as the
 * original): temporary passwords are returned once to the Super Admin.
 */
class ShopAdminManagementService
{
    /** @return array{0:int,1:array} */
    public function handle(string $function, ?string $callerId, array $body): array
    {
        if (! $callerId) {
            return [401, ['error' => 'Unauthorized']];
        }
        if (! Authz::isSuperAdmin($callerId)) {
            return [403, ['error' => 'Forbidden: super_admin required']];
        }
        $userId = (string) ($body['user_id'] ?? '');
        $shopId = (string) ($body['shop_id'] ?? '');
        if ($userId === '' || $shopId === '') {
            return [400, ['error' => 'user_id and shop_id are required']];
        }
        if ($userId === $callerId) {
            return [400, ['error' => 'Cannot modify your own account']];
        }
        // Only a shop admin of this shop, and never a super admin.
        if (Authz::isSuperAdmin($userId)) {
            return [403, ['error' => 'Cannot modify a super_admin account']];
        }
        $membership = UserShopRole::where('user_id', $userId)->where('shop_id', $shopId)->where('role', 'shop_admin')->first();
        if (! $membership) {
            return [404, ['error' => 'Target is not a Shop Admin for this shop.']];
        }

        return DB::transaction(fn () => match ($function) {
            'send-shop-invitation' => $this->sendInvitation($userId, $shopId, (string) ($body['channel'] ?? 'email')),
            'cancel-shop-invitation' => $this->cancelInvitation($userId, $shopId, $callerId),
            'reset-shop-admin-password' => $this->resetPassword($userId),
            'manage-shop-admin-lifecycle' => $this->lifecycle($userId, $membership, (string) ($body['action'] ?? '')),
        });
    }

    private function invitation(string $userId, string $shopId): ?WelcomeEmail
    {
        return WelcomeEmail::where('user_id', $userId)->where('shop_id', $shopId)->orderByDesc('created_at')->first();
    }

    private function newPassword(string $userId): string
    {
        $password = Str::password(14, symbols: false).'9a';
        User::findOrFail($userId)->forceFill(['password' => Hash::make($password)])->save();
        DB::table('personal_access_tokens')->where('tokenable_id', $userId)->delete();

        return $password;
    }

    private function sendInvitation(string $userId, string $shopId, string $channel): array
    {
        if ($channel === 'sms') {
            return [501, ['error' => 'SMS invitations are not yet supported.']];
        }
        $invite = $this->invitation($userId, $shopId);
        if (! $invite) {
            return [404, ['error' => 'No invitation on file for this admin']];
        }
        if ($invite->status === 'accepted') {
            return [409, ['error' => 'Invitation already accepted.']];
        }
        if ($invite->status === 'cancelled') {
            return [409, ['error' => 'Invitation was cancelled. Create a new admin to invite.']];
        }

        $resend = (int) $invite->sent_count > 0 || in_array($invite->status, ['sent', 'expired', 'resent'], true);
        $password = $invite->temp_password;
        if ($resend) {
            $password = $this->newPassword($userId);
            Profile::where('user_id', $userId)->update(['must_change_password' => true, 'status' => 'pending']);
        }
        $expires = now()->addDays(max(1, (int) env('SHOP_INVITATION_EXPIRY_DAYS', 7)));
        $invite->forceFill([
            'status' => 'sent', 'sent_at' => $invite->sent_at ?? now(), 'last_sent_at' => now(),
            'sent_count' => (int) $invite->sent_count + 1, 'expires_at' => $expires, 'temp_password' => $password,
        ])->save();

        $delivered = false;
        $mailer = app(\App\Services\Org\OrganizationMailer::class);
        if ($mailer->ready() && $invite->recipient_email) {
            try {
                $mailer->send($invite->recipient_email, 'Your shop account',
                    "Your shop account is ready.\n\nSign in: ".$mailer->siteUrl()."/shop/login\nEmail: {$invite->recipient_email}\n"
                    ."Temporary password: {$password}\n\nYou will be asked to choose a new password. "
                    ."This password works until ".$expires->format('d M Y').'.');
                $delivered = true;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return [200, [
            'ok' => true, 'delivered' => $delivered, 'recipient_email' => $invite->recipient_email,
            'login_url' => $invite->login_url, 'temp_password' => $password, 'resent' => $resend,
            'expires_at' => $expires->toIso8601String(),
        ]];
    }

    private function cancelInvitation(string $userId, string $shopId, string $callerId): array
    {
        $invite = $this->invitation($userId, $shopId);
        if (! $invite) {
            return [404, ['error' => 'No invitation on file for this admin']];
        }
        if ($invite->status === 'accepted') {
            return [409, ['error' => 'Cannot cancel an accepted invitation.']];
        }
        if ($invite->status === 'cancelled') {
            return [200, ['ok' => true, 'already' => true]];
        }
        $invite->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $callerId])->save();
        Profile::where('user_id', $userId)->update(['status' => 'disabled']);
        DB::table('personal_access_tokens')->where('tokenable_id', $userId)->delete();

        return [200, ['ok' => true]];
    }

    private function resetPassword(string $userId): array
    {
        $password = $this->newPassword($userId);
        Profile::where('user_id', $userId)->update(['must_change_password' => true]);

        return [200, ['ok' => true, 'temp_password' => $password]];
    }

    private function lifecycle(string $userId, UserShopRole $membership, string $action): array
    {
        // The role status enum is active|suspended|revoked.
        $map = ['suspend' => ['suspended', 'suspended'], 'reactivate' => ['active', 'active'], 'disable' => ['disabled', 'revoked']];
        if (! isset($map[$action])) {
            return [400, ['error' => 'Invalid action']];
        }
        [$profileStatus, $roleStatus] = $map[$action];
        Profile::where('user_id', $userId)->update(['status' => $profileStatus, 'updated_at' => now()]);
        $membership->forceFill(['status' => $roleStatus])->save();
        if ($action !== 'reactivate') {
            DB::table('personal_access_tokens')->where('tokenable_id', $userId)->delete();
        }

        return [200, ['ok' => true, 'status' => $profileStatus]];
    }
}
