<?php

namespace App\Services\Admin;

use App\Models\AuditLog;
use App\Models\Shop;
use App\Models\ShopImpersonationSession;
use App\Models\ShopImpersonationToken;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of the Super-Admin "open this shop" impersonation flow
 * (`create_shop_impersonation` / `consume_shop_impersonation` /
 * `end_shop_impersonation` RPCs). This feature was previously entirely
 * unwired in Laravel (frontend: src/pages/Shops.tsx "open shop" button,
 * src/pages/shop/ShopImpersonate.tsx, src/components/
 * ShopImpersonationBanner.tsx) — clicking "open shop" from the Shops admin
 * list has never worked since the Laravel cutover. Found during the
 * 2026-12-22 organization/multi-shop audit.
 *
 * Flow (unchanged from the original): Super Admin mints a short-lived
 * (60s), single-use, hashed token scoped to one shop (create); a new
 * browser tab immediately exchanges that token for a persistent,
 * server-recorded impersonation session (consume) and stores the session
 * client-side (sessionStorage, via ImpersonationContext) to drive
 * ShopContext's activeShopId for the rest of that tab's life; closing the
 * tab (or an explicit "exit impersonation") marks the session ended
 * (end). Authorization for every subsequent action taken while
 * impersonating still runs through the caller's own Super Admin bypass in
 * Authz/ShopScope — this session record is an audit trail, not an access
 * grant in itself (confirmed: no RLS policy or Laravel policy ever reads
 * shop_impersonation_sessions for authorization, in either the original
 * or the port).
 */
class ShopImpersonationService
{
    /** @return array{token:string, expires_at:string} */
    public function create(?string $uid, string $shopId, ?string $reason): array
    {
        if (! $uid) {
            throw new \Exception('Not authenticated');
        }
        if (! Authz::isSuperAdmin($uid)) {
            throw new \Exception('Only Super Admin may impersonate shops');
        }

        $shop = Shop::find($shopId);
        if (! $shop) {
            throw new \Exception('Shop not found');
        }

        // Sweep stale tokens, matching the original function's own cleanup step.
        ShopImpersonationToken::withoutShopScope()->where(function ($q) {
            $q->where('expires_at', '<', now()->subHour())
                ->orWhere(function ($q2) {
                    $q2->whereNotNull('used_at')->where('used_at', '<', now()->subHour());
                });
        })->delete();

        $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $expiresAt = now()->addSeconds(60);

        ShopImpersonationToken::create([
            'token_hash' => hash('sha256', $raw),
            'shop_id' => $shop->id,
            'actor_user_id' => $uid,
            'reason' => $reason !== '' ? $reason : null,
            'expires_at' => $expiresAt,
        ]);

        AuditLog::create([
            'shop_id' => $shop->id,
            'entity_type' => 'shop_impersonation',
            'entity_id' => $shop->id,
            'action' => 'token_created',
            'user_id' => $uid,
            'details' => ['expires_at' => $expiresAt->toIso8601String(), 'reason' => $reason],
        ]);

        return ['token' => $raw, 'expires_at' => $expiresAt->toIso8601String()];
    }

    /** @return array{session_id:string, shop_id:string, shop_code:?string, shop_name:?string, actor_user_id:string, expires_at:string} */
    public function consume(?string $uid, ?string $token, ?string $ip, ?string $ua): array
    {
        if (! $uid) {
            throw new \Exception('Not authenticated');
        }
        if (! $token || strlen($token) < 20) {
            throw new \Exception('Invalid token');
        }

        $hash = hash('sha256', $token);

        return DB::transaction(function () use ($uid, $hash, $ip, $ua) {
            $tok = ShopImpersonationToken::withoutShopScope()->where('token_hash', $hash)->lockForUpdate()->first();
            if (! $tok) {
                throw new \Exception('Invalid or unknown impersonation token');
            }
            if ((string) $tok->actor_user_id !== (string) $uid) {
                throw new \Exception('Token does not belong to caller');
            }
            if ($tok->used_at !== null) {
                throw new \Exception('Token already used');
            }
            if ($tok->expires_at->lt(now())) {
                throw new \Exception('Token expired');
            }
            if (! Authz::isSuperAdmin($uid)) {
                throw new \Exception('Only Super Admin may impersonate shops');
            }

            $session = ShopImpersonationSession::create([
                'shop_id' => $tok->shop_id,
                'actor_user_id' => $uid,
                'ip' => $ip,
                'user_agent' => $ua,
                'reason' => $tok->reason,
            ]);

            $tok->used_at = now();
            $tok->session_id = $session->id;
            $tok->save();

            AuditLog::create([
                'shop_id' => $tok->shop_id,
                'entity_type' => 'shop_impersonation',
                'entity_id' => $tok->shop_id,
                'action' => 'session_started',
                'user_id' => $uid,
                'details' => ['session_id' => $session->id, 'ip' => $ip, 'user_agent' => $ua],
            ]);

            $shop = Shop::find($tok->shop_id);

            return [
                'session_id' => $session->id,
                'shop_id' => $shop?->id,
                'shop_code' => $shop?->code,
                'shop_name' => $shop?->name,
                'actor_user_id' => $uid,
                'expires_at' => $tok->expires_at->toIso8601String(),
            ];
        });
    }

    /** @return array{} */
    public function end(?string $uid, string $sessionId): array
    {
        if (! $uid) {
            throw new \Exception('Not authenticated');
        }

        return DB::transaction(function () use ($uid, $sessionId) {
            $sess = ShopImpersonationSession::withoutShopScope()->where('id', $sessionId)->lockForUpdate()->first();
            if (! $sess) {
                return [];
            }
            if ((string) $sess->actor_user_id !== (string) $uid) {
                throw new \Exception('Session does not belong to caller');
            }
            if ($sess->ended_at !== null) {
                return [];
            }

            $sess->ended_at = now();
            $sess->duration_seconds = max(0, now()->diffInSeconds($sess->started_at));
            $sess->save();

            AuditLog::create([
                'shop_id' => $sess->shop_id,
                'entity_type' => 'shop_impersonation',
                'entity_id' => $sess->shop_id,
                'action' => 'session_ended',
                'user_id' => $uid,
                'details' => ['session_id' => $sess->id],
            ]);

            return [];
        });
    }
}
