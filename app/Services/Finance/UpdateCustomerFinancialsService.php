<?php

namespace App\Services\Finance;

use App\Models\Customer;
use App\Services\Authz;

/**
 * Faithful port of update_customer_financials(_id uuid, _credit_limit
 * numeric, _opening_balance numeric). No active-shop requirement in the
 * original - authorization is purely: super_admin, OR has_shop_role(uid,
 * customer's own shop_id, ['shop_admin']) (ported via
 * Authz::hasShopRole($uid, $shopId, ['shop_admin'])). Either argument
 * being null leaves that column unchanged (COALESCE semantics) - NOT a
 * "set to null" - reproduced by only including a key in the update array
 * when its value is non-null.
 */
class UpdateCustomerFinancialsService
{
    public function run(?string $uid, string $customerId, ?float $creditLimit, ?float $openingBalance): void
    {
        $customer = Customer::withoutShopScope()->where('id', $customerId)->first();
        if (! $customer) {
            abort(404, 'Customer not found');
        }

        if (! (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $customer->shop_id, ['shop_admin']))) {
            abort(403, 'Not authorized');
        }

        $updates = [];
        if ($creditLimit !== null) {
            $updates['credit_limit'] = $creditLimit;
        }
        if ($openingBalance !== null) {
            $updates['opening_balance'] = $openingBalance;
        }

        if ($updates !== []) {
            Customer::withoutShopScope()->where('id', $customerId)->update($updates);
        }
    }
}
