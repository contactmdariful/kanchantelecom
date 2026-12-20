<?php

namespace App\Services\Finance;

use App\Models\AuditLog;
use App\Models\Purchase;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of update_purchase_metadata(_purchase_id uuid,
 * _reference_no text DEFAULT NULL, _notes text DEFAULT NULL). No
 * active-shop requirement - authorization is super_admin OR
 * Authz::isShopMember($uid, purchase's own shop_id) (any active role,
 * not just admin/manager). Refuses to edit a cancelled purchase.
 *
 * reference_no uses COALESCE(NULLIF(btrim(_reference_no), ''),
 * reference_no) - a null OR blank/whitespace-only _reference_no leaves
 * the column unchanged; notes has NO such guard and is set verbatim
 * (including to null) - this asymmetry between the two fields is the
 * original's own behavior, not a porting gap. Logs an 'update_metadata'
 * audit_logs entry recording old and new values for both fields.
 */
class UpdatePurchaseMetadataService
{
    public function run(?string $uid, string $purchaseId, ?string $referenceNo, ?string $notes): string
    {
        if (! $uid) {
            abort(403, 'Not authenticated');
        }

        $purchase = Purchase::withoutShopScope()->where('id', $purchaseId)->first();
        if (! $purchase) {
            abort(404, 'Purchase not found');
        }

        if (! (Authz::isSuperAdmin($uid) || Authz::isShopMember($uid, $purchase->shop_id))) {
            abort(403, 'Access denied for this shop');
        }

        if ($purchase->status === 'cancelled') {
            abort(422, 'Cannot edit a cancelled purchase');
        }

        $trimmedRef = $referenceNo !== null ? trim($referenceNo) : null;
        $newReferenceNo = ($trimmedRef !== null && $trimmedRef !== '') ? $trimmedRef : $purchase->reference_no;

        DB::transaction(function () use ($uid, $purchaseId, $purchase, $newReferenceNo, $notes) {
            Purchase::withoutShopScope()->where('id', $purchaseId)->update([
                'reference_no' => $newReferenceNo,
                'notes' => $notes,
            ]);

            AuditLog::create([
                'user_id' => $uid,
                'entity_type' => 'purchase',
                'entity_id' => $purchaseId,
                'action' => 'update_metadata',
                'details' => [
                    'old' => ['reference_no' => $purchase->reference_no, 'notes' => $purchase->notes],
                    'new' => ['reference_no' => $newReferenceNo, 'notes' => $notes],
                ],
            ]);
        });

        return $purchaseId;
    }
}
