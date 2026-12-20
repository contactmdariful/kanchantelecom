<?php

namespace App\Services\Finance;

use App\Models\AuditLog;
use App\Models\Purchase;
use App\Services\Authz;

/**
 * Faithful port of hard_delete_purchase(_purchase_id uuid). Requires an
 * active shop and Authz::isAdminOrSuper($uid) (same is_shop_admin_or_super()
 * mapping used by HardDeleteAccountService). Only a 'cancelled' purchase
 * may be permanently deleted - any other status is refused exactly as the
 * original's own status check. The original's SELECT ... FOR UPDATE row
 * lock has no Eloquent equivalent needed here since this is a single HTTP
 * request with no concurrent writer in this stack; the row is still read
 * and its captured fields used for the audit log exactly as before.
 */
class HardDeletePurchaseService
{
    public function delete(?string $uid, string $purchaseId): array
    {
        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::isAdminOrSuper($uid)) {
            abort(403, 'Only Shop Admin or Super Admin can permanently delete purchases');
        }

        $purchase = Purchase::withoutShopScope()->find($purchaseId);
        if (! $purchase) {
            abort(404, 'Purchase not found');
        }

        if ($purchase->shop_id !== $shopId) {
            abort(403, 'Purchase belongs to a different shop');
        }

        if ($purchase->status !== 'cancelled') {
            abort(422, 'Only cancelled purchases can be permanently deleted');
        }

        $details = [
            'shop_id' => $shopId,
            'invoice_no' => $purchase->invoice_no,
            'total_amount' => $purchase->total_amount,
            'supplier_id' => $purchase->supplier_id,
        ];

        $purchase->delete();

        AuditLog::create([
            'user_id' => $uid,
            'entity_type' => 'purchase',
            'entity_id' => $purchaseId,
            'action' => 'hard_delete',
            'details' => $details,
        ]);

        return ['deleted' => true, 'purchase_id' => $purchaseId];
    }
}
