<?php

namespace App\Services\Purchasing;

use App\Models\PurNumberCounter;

/**
 * Faithful port of pur_next_number(_shop_id, _kind, _prefix). Same
 * atomic-upsert-then-return-the-pre-increment-value semantics as
 * CreateQuickPurchaseService::assignReferenceNo() (which is this same
 * logic, inlined, for the hardcoded 'purchase'/'PUR' case before this
 * shared helper existed) -- factored out here so
 * PurPostReturnService/PurPostProductReturnService don't duplicate it a
 * third time for the 'return'/'PRT' case.
 *
 * PurNumberCounter has a composite (shop_id, kind) primary key, not a
 * single `id` column, so (matching the established
 * SupplierPurchaseBalance precedent elsewhere in this codebase) this
 * reads-then-writes through the query builder directly, under a row
 * lock, rather than calling ->update() on a loaded model instance.
 */
class PurNextNumberService
{
    public function next(string $shopId, string $kind, string $prefix): string
    {
        $query = PurNumberCounter::withoutShopScope()->where('shop_id', $shopId)->where('kind', $kind);
        $counter = $query->clone()->lockForUpdate()->first();

        if ($counter) {
            $seq = (int) $counter->next_seq;
            $query->update(['next_seq' => $seq + 1]);
        } else {
            $seq = 1;
            PurNumberCounter::withoutShopScope()->create(['shop_id' => $shopId, 'kind' => $kind, 'next_seq' => 2]);
        }

        return $prefix.'-'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
    }
}
