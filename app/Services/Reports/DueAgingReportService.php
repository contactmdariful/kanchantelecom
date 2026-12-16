<?php

namespace App\Services\Reports;

use App\Models\Due;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;

/**
 * Full due-aging listing (the detailed counterpart to
 * DashboardOverviewService::customerDueOverview()'s top-5 summary widget).
 * Same eligibility rule as every other due-facing report: open dues
 * (pending/partial, remaining_amount > 0) whose sale is not cancelled --
 * cancel_sale's port auto-resolves and zeroes out dues on a cancelled sale,
 * so cancelled-sale dues never appear here by construction, matching the
 * original behavior without needing an extra filter.
 */
class DueAgingReportService
{
    public function run(?string $uid, array $filters = []): array
    {
        $shopId = $this->shop($uid);
        $today = Carbon::parse(\App\Services\BdDate::today())->startOfDay();

        $q = Due::where('dues.shop_id', $shopId)
            ->whereIn('dues.status', ['pending', 'partial'])
            ->where('dues.remaining_amount', '>', 0)
            ->join('sales', 'sales.id', '=', 'dues.sale_id')
            ->whereIn('sales.status', ['confirmed', 'partially_returned', 'returned'])
            ->leftJoin('customers', 'customers.id', '=', 'dues.customer_id');

        if (!empty($filters['customer_id'])) {
            $q->where('dues.customer_id', $filters['customer_id']);
        }
        if (!empty($filters['min_days'])) {
            $cutoff = $today->copy()->subDays((int) $filters['min_days'])->toDateString();
            $q->where('sales.date', '<=', $cutoff);
        }

        $rows = $q->orderBy('sales.date')
            ->get([
                'dues.id', 'dues.customer_id', 'dues.sale_id', 'dues.total_amount',
                'dues.paid_amount', 'dues.remaining_amount', 'dues.status',
                'customers.name as customer_name', 'customers.phone as customer_phone',
                'sales.invoice_no', 'sales.date as sale_date',
            ]);

        $bucketOf = function (int $days) {
            if ($days <= 30) {
                return 'fresh';
            }
            if ($days <= 60) {
                return 'mid';
            }

            return 'old';
        };

        $buckets = ['fresh' => 0.0, 'mid' => 0.0, 'old' => 0.0];
        $out = $rows->map(function ($r) use ($today, $bucketOf, &$buckets) {
            $days = $r->sale_date
                ? max(0, $today->diffInDays(Carbon::parse($r->sale_date)->startOfDay()))
                : 0;
            $bucket = $bucketOf($days);
            $buckets[$bucket] += (float) $r->remaining_amount;

            return [
                'dueId' => $r->id,
                'customerId' => $r->customer_id,
                'customerName' => $r->customer_name ?: '—',
                'customerPhone' => $r->customer_phone,
                'invoiceNo' => $r->invoice_no,
                'saleDate' => $r->sale_date,
                'daysOutstanding' => $days,
                'bucket' => $bucket,
                'totalAmount' => (float) $r->total_amount,
                'paidAmount' => (float) $r->paid_amount,
                'remainingAmount' => (float) $r->remaining_amount,
            ];
        })->values();

        return [
            'rows' => $out,
            'count' => $out->count(),
            'totalRemaining' => array_sum($buckets),
            'buckets' => $buckets,
        ];
    }

    private function shop(?string $uid): string
    {
        $shopId = Authz::currentShopId($uid);
        if ($shopId === null) {
            throw new AuthorizationException('No active shop context. Please select a shop first.');
        }

        return $shopId;
    }
}
