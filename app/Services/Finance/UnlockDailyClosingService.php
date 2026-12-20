<?php

namespace App\Services\Finance;

use App\Models\AuditLog;
use App\Models\DailyClosing;
use App\Services\Authz;

/**
 * Faithful port of unlock_daily_closing(_id). Requires an active shop
 * (assert_active_shop() equivalent - throws if the caller has none),
 * requires is_manager(), and requires the closing belong to the caller's
 * own active shop UNLESS the caller is super_admin (who may unlock any
 * shop's closing). Deletes the daily_closings row and logs an
 * 'unlock'/'daily_closing' audit_logs entry with the closing's own
 * closing_no/date/account_id captured in `details` BEFORE the delete -
 * exactly as the original captures v_row before DELETE.
 */
class UnlockDailyClosingService
{
    public function run(?string $uid, string $id): array
    {
        Authz::assertActiveShop($uid);

        if (! Authz::isManager($uid)) {
            abort(403, 'Only managers can unlock closings');
        }

        $row = DailyClosing::withoutShopScope()->find($id);
        if ($row === null) {
            abort(404, 'Closing not found');
        }

        $shopId = Authz::currentShopId($uid);
        if ($row->shop_id !== $shopId && ! Authz::isSuperAdmin($uid)) {
            abort(403, 'Closing belongs to a different shop');
        }

        $closingNo = $row->closing_no;
        $date = $row->date;
        $accountId = $row->account_id;

        $row->delete();

        AuditLog::create([
            'user_id' => $uid,
            'entity_type' => 'daily_closing',
            'entity_id' => $id,
            'action' => 'unlock',
            'details' => [
                'closing_no' => $closingNo,
                'date' => $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : $date,
                'account_id' => $accountId,
            ],
        ]);

        return ['unlocked_no' => $closingNo];
    }
}
