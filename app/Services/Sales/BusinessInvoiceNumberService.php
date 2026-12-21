<?php

namespace App\Services\Sales;

use App\Models\BusinessInvoiceCounter;

/**
 * Faithful port of the original Postgres trigger
 * `trg_sales_assign_invoice_no()` (fired BEFORE INSERT on `sales`), which
 * read:
 *
 *   n := nextval('public.business_invoice_seq')::text;
 *   NEW.business_invoice_no := 'INV-' || CASE WHEN length(n) < 3
 *       THEN LPAD(n, 3, '0') ELSE n END;
 *
 * Note this sequence is global across all shops - not per-shop like
 * PurNumberCounter/pur_next_number(). Uses the same atomic
 * lock-then-increment pattern as PurNextNumberService for safety under
 * concurrent sale creation.
 */
class BusinessInvoiceNumberService
{
    public function next(): string
    {
        $counter = BusinessInvoiceCounter::query()->lockForUpdate()->find(1);

        if ($counter) {
            $seq = (int) $counter->next_seq;
            BusinessInvoiceCounter::query()->where('id', 1)->update(['next_seq' => $seq + 1]);
        } else {
            // Defensive fallback only - the migration that creates this
            // table always seeds row id=1, so this path shouldn't be hit
            // in practice.
            $seq = 1;
            BusinessInvoiceCounter::query()->create(['id' => 1, 'next_seq' => 2]);
        }

        $n = (string) $seq;

        return 'INV-'.(strlen($n) < 3 ? str_pad($n, 3, '0', STR_PAD_LEFT) : $n);
    }
}
