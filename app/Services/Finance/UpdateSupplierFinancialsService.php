<?php

namespace App\Services\Finance;

use App\Models\Supplier;
use App\Services\Authz;

/**
 * Faithful port of update_supplier_financials(_id uuid, _opening_balance
 * numeric). Same authorization shape as UpdateCustomerFinancialsService:
 * super_admin OR has_shop_role(uid, supplier's own shop_id, ['shop_admin']),
 * no active-shop requirement. A null _opening_balance leaves the column
 * unchanged (COALESCE semantics).
 */
class UpdateSupplierFinancialsService
{
    public function run(?string $uid, string $supplierId, ?float $openingBalance): void
    {
        $supplier = Supplier::withoutShopScope()->where('id', $supplierId)->first();
        if (! $supplier) {
            abort(404, 'Supplier not found');
        }

        if (! (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $supplier->shop_id, ['shop_admin']))) {
            abort(403, 'Not authorized');
        }

        if ($openingBalance !== null) {
            Supplier::withoutShopScope()->where('id', $supplierId)->update(['opening_balance' => $openingBalance]);
        }
    }
}
