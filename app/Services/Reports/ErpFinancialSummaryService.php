<?php

namespace App\Services\Reports;

use App\Models\Sale;
use App\Models\Transaction;

/**
 * Faithful port of the get_erp_financial_summary(_from_date, _to_date,
 * _account_id) RPC. All three parameters are optional/nullable, each
 * independently gating its own filter (from_date and to_date each only
 * constrain one side of the range when given alone).
 *
 * Deliberately has NO authorization check at all, matching the original's
 * body exactly (SECURITY DEFINER with no role/caller check whatsoever -
 * any authenticated caller gets the full, unscoped (not shop-filtered)
 * aggregate across every sale system-wide). This means the Sale/
 * Transaction models' usual BelongsToShop/ShopScope global scope
 * (which auto-restricts to the caller's active shop, or returns zero
 * rows if they have none) must be explicitly bypassed here via
 * withoutShopScope() - keeping that scope would silently narrow this
 * RPC to a shop-filtered view no caller of the original ever gets,
 * and would zero it out entirely for a caller with no active shop
 * where the original returns the full cross-shop total.
 */
class ErpFinancialSummaryService
{
    public function summary(?string $fromDate, ?string $toDate, ?string $accountId): array
    {
        $salesQuery = Sale::withoutShopScope()->where('status', 'confirmed');
        if ($fromDate !== null) {
            $salesQuery->where('date', '>=', $fromDate);
        }
        if ($toDate !== null) {
            $salesQuery->where('date', '<=', $toDate);
        }
        $sales = $salesQuery->get();

        $totalGrossSale = (float) $sales->sum('subtotal');
        $totalDiscount = (float) $sales->sum('discount_amount');
        $totalNetSale = (float) $sales->sum('total_amount');
        $totalCustomerPaid = (float) $sales->sum('customer_paid');
        $totalChangeReturned = (float) $sales->sum('change_amount');
        $totalActualCollection = (float) $sales->sum(fn ($s) => (float) $s->customer_paid - (float) $s->change_amount);
        $totalDueCreated = (float) $sales->sum('due_amount');

        $cashInQuery = Transaction::withoutShopScope()->where('type', 'credit')->where('status', 'active');
        $cashOutQuery = Transaction::withoutShopScope()->where('type', 'debit')->where('status', 'active');
        foreach ([$cashInQuery, $cashOutQuery] as $q) {
            if ($fromDate !== null) {
                $q->where('date', '>=', $fromDate);
            }
            if ($toDate !== null) {
                $q->where('date', '<=', $toDate);
            }
            if ($accountId !== null) {
                $q->where('account_id', $accountId);
            }
        }

        return [
            'total_gross_sale' => $totalGrossSale,
            'total_discount' => $totalDiscount,
            'total_net_sale' => $totalNetSale,
            'total_customer_paid' => $totalCustomerPaid,
            'total_change_returned' => $totalChangeReturned,
            'total_actual_collection' => $totalActualCollection,
            'total_due_created' => $totalDueCreated,
            'total_cash_in' => (float) $cashInQuery->sum('amount'),
            'total_cash_out' => (float) $cashOutQuery->sum('amount'),
        ];
    }
}
