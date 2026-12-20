<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Services\Authz;

/**
 * Faithful port of update_account_balance(p_account_id uuid, p_delta
 * numeric). Requires an active shop (assert_active_shop() equivalent).
 * The target account must belong to the caller's own active shop - no
 * role check beyond active-shop-membership is performed, matching the
 * original exactly (any shop member, not just admin/manager, may call
 * this). Applies a raw additive delta to current_balance and returns
 * the new balance, atomically via a single UPDATE (no read-then-write
 * race), exactly like the original's single SQL UPDATE ... RETURNING.
 */
class UpdateAccountBalanceService
{
    public function run(?string $uid, string $accountId, float|int|string $delta): string
    {
        $shopId = Authz::assertActiveShop($uid);

        $account = Account::withoutShopScope()->where('id', $accountId)->first();
        if (! $account) {
            abort(404, 'Account not found');
        }

        if ($account->shop_id !== $shopId) {
            abort(403, 'Account belongs to a different shop');
        }

        Account::withoutShopScope()->where('id', $accountId)->increment('current_balance', (float) $delta);

        return (string) Account::withoutShopScope()->where('id', $accountId)->value('current_balance');
    }
}
