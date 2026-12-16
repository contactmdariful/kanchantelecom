<?php

namespace App\Services\Audit;

use App\Models\AccessDenialLog;
use App\Models\Profile;
use App\Models\WelcomeEmail;
use App\Services\Authz;
use Carbon\Carbon;

/**
 * Faithful port of the Postgres `log_access_denial(...)` and
 * `mark_password_changed()` RPCs.
 */
class AccessLogService
{
    /**
     * Port of log_access_denial(_operation, _resource, _resource_id,
     * _error_code, _reason, _source). Identity/shop are stamped
     * server-side from the authenticated session, never from caller
     * input. Includes the original's 1-per-minute flood guard for an
     * identical (user, operation, resource) triple.
     */
    public function logAccessDenial(
        ?string $uid,
        string $operation,
        ?string $resource = null,
        ?string $resourceId = null,
        ?string $errorCode = null,
        ?string $reason = null,
        string $source = 'client',
    ): void {
        $shopId = null;
        try {
            $shopId = Authz::currentShopId($uid);
        } catch (\Throwable) {
            $shopId = null;
        }

        $operation = mb_substr($operation, 0, 120);
        $resource = $resource !== null ? mb_substr($resource, 0, 120) : null;

        $recentDuplicate = AccessDenialLog::query()
            ->where(function ($q) use ($uid) {
                $uid === null ? $q->whereNull('user_id') : $q->where('user_id', $uid);
            })
            ->where(function ($q) use ($operation) {
                $q->where('operation', $operation);
            })
            ->where(function ($q) use ($resource) {
                $resource === null ? $q->whereNull('resource') : $q->where('resource', $resource);
            })
            ->where('occurred_at', '>', Carbon::now()->subMinute())
            ->exists();

        if ($recentDuplicate) {
            return;
        }

        AccessDenialLog::create([
            'occurred_at' => Carbon::now(),
            'user_id' => $uid,
            'shop_id' => $shopId,
            'source' => mb_substr($source ?: 'client', 0, 32),
            'operation' => $operation,
            'resource' => $resource,
            'resource_id' => $resourceId,
            'error_code' => $errorCode !== null ? mb_substr($errorCode, 0, 32) : null,
            'reason' => $reason !== null ? mb_substr($reason, 0, 300) : null,
        ]);
    }

    /**
     * Port of mark_password_changed(): clears the must-change-password
     * flag on the caller's own profile and marks any pending welcome
     * email as accepted.
     */
    public function markPasswordChanged(?string $uid): void
    {
        if ($uid === null) {
            abort(401, 'not authenticated');
        }

        Profile::where('user_id', $uid)->update([
            'must_change_password' => false,
            'password_changed_at' => Carbon::now(),
        ]);

        WelcomeEmail::where('user_id', $uid)
            ->whereIn('status', ['pending', 'sent', 'resent', 'expired', 'consumed'])
            ->update([
                'status' => 'accepted',
                'accepted_at' => Carbon::now(),
            ]);
    }
}
