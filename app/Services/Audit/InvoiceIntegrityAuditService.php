<?php

namespace App\Services\Audit;

use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of audit_invoice_integrity(). Same scoping rule as
 * AccountReconciliationAuditService: scoped to the caller's own
 * current_shop_id() with no super_admin bypass - a shop-less caller
 * (super_admin included) gets all-zero counts, matching the original's
 * `s.shop_id = public.current_shop_id()` never matching a NULL shop_id.
 * Built on raw DB::table() for the same reason (avoid ShopScope's
 * super_admin bypass accidentally widening this beyond the original).
 */
class InvoiceIntegrityAuditService
{
    private const INVOICE_FORMAT_REGEX = '/^INV-[0-9]{3,}$/';

    public function run(?string $uid): array
    {
        $shopId = Authz::currentShopId($uid);
        if ($shopId === null) {
            return [
                'total_sales' => 0,
                'missing_invoice_no' => 0,
                'invalid_format' => 0,
                'duplicate_invoice_no' => 0,
                'orphan_customer_links' => 0,
            ];
        }

        $totalSales = (int) DB::table('sales')->where('shop_id', $shopId)->count();

        $missingInvoiceNo = (int) DB::table('sales')->where('shop_id', $shopId)
            ->where(fn ($q) => $q->whereNull('business_invoice_no')->orWhere('business_invoice_no', ''))
            ->count();

        $invoiceNos = DB::table('sales')->where('shop_id', $shopId)
            ->whereNotNull('business_invoice_no')
            ->pluck('business_invoice_no');

        $invalidFormat = $invoiceNos->filter(fn ($no) => ! preg_match(self::INVOICE_FORMAT_REGEX, (string) $no))->count();

        $duplicateInvoiceNo = $invoiceNos->countBy()->filter(fn ($c) => $c > 1)->sum(fn ($c) => $c - 1);

        $orphanCustomerLinks = (int) DB::table('sales as s')
            ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.shop_id', $shopId)
            ->whereNotNull('s.customer_id')
            ->whereNull('c.id')
            ->count();

        return [
            'total_sales' => $totalSales,
            'missing_invoice_no' => $missingInvoiceNo,
            'invalid_format' => (int) $invalidFormat,
            'duplicate_invoice_no' => (int) $duplicateInvoiceNo,
            'orphan_customer_links' => $orphanCustomerLinks,
        ];
    }
}
