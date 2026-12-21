<?php

namespace App\Models\Concerns;

use App\Services\Sales\BusinessInvoiceNumberService;

/**
 * Apply to the Sale model only. Faithful port of the original Postgres
 * BEFORE INSERT trigger `trg_sales_assign_invoice_no()`, which assigned
 * `business_invoice_no` from a global sequence whenever it was NULL. This
 * is a model-event hook (not confined to one Service class) so it applies
 * to every code path that creates a Sale row, the same unconditional
 * guarantee the original DB-level trigger gave.
 */
trait AssignsBusinessInvoiceNo
{
    public static function bootAssignsBusinessInvoiceNo(): void
    {
        static::creating(function ($model) {
            if (empty($model->business_invoice_no)) {
                $model->business_invoice_no = app(BusinessInvoiceNumberService::class)->next();
            }
        });
    }
}
