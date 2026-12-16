<?php

namespace App\Services\Reports;

use App\Models\Sale;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Port of get_erp_sales_report(shop uuid, date_from date, date_to date,
 * sale_type text, status text, customer_id uuid, payment_account_id uuid,
 * search text, page int, page_size int, sort_by text, sort_dir text).
 *
 * Original Postgres function builds the filter/sort clause dynamically with
 * string concatenation (safe there only because every value is bound via
 * USING ... with format(%L) quoting). Laravel reproduces it with a normal
 * query builder instead -- no string concatenation needed, so this is a
 * strictly safer equivalent, not just a faithful port. Pagination and
 * sort-column allow-list exactly mirror the original's behavior: an
 * unrecognized sort_by/sort_dir in the original silently falls back to
 * date desc, so this does the same rather than erroring.
 */
class SalesSummaryReportService
{
    private const SORTABLE = ['date', 'invoice_no', 'total_amount', 'paid_amount', 'due_amount', 'created_at'];

    public function run(?string $uid, array $filters): array
    {
        $shopId = $this->shop($uid);

        $page = max(1, (int) ($filters['page'] ?? 1));
        $pageSize = min(200, max(1, (int) ($filters['page_size'] ?? 25)));
        $sortBy = in_array($filters['sort_by'] ?? null, self::SORTABLE, true) ? $filters['sort_by'] : 'date';
        $sortDir = strtolower($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $q = Sale::where('shop_id', $shopId)->with('customer:id,name,phone');

        if (!empty($filters['date_from'])) {
            $q->where('date', '>=', $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $q->where('date', '<=', $filters['date_to']);
        }
        if (!empty($filters['sale_type'])) {
            $q->where('sale_type', $filters['sale_type']);
        }
        if (!empty($filters['status'])) {
            $q->where('status', $filters['status']);
        } else {
            // Original defaults to excluding 'cancelled' sales when no explicit
            // status filter is given, matching every other report in the app.
            $q->where('status', '!=', 'cancelled');
        }
        if (!empty($filters['customer_id'])) {
            $q->where('customer_id', $filters['customer_id']);
        }
        if (!empty($filters['payment_account_id'])) {
            $q->where('payment_account_id', $filters['payment_account_id']);
        }
        if (!empty($filters['search'])) {
            $term = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $filters['search']) . '%';
            $q->where(function ($w) use ($term) {
                $w->where('invoice_no', 'like', $term)
                    ->orWhere('business_invoice_no', 'like', $term)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term)->orWhere('phone', 'like', $term));
            });
        }

        $totalRow = (clone $q)->selectRaw(
            'COUNT(*) as cnt, COALESCE(SUM(total_amount),0) as total, '.
            'COALESCE(SUM(paid_amount),0) as paid, COALESCE(SUM(due_amount),0) as due'
        )->first();

        $rows = $q->orderBy($sortBy, $sortDir)->orderBy('id')
            ->forPage($page, $pageSize)
            ->get();

        return [
            'rows' => $rows,
            'page' => $page,
            'pageSize' => $pageSize,
            'totalCount' => (int) $totalRow->cnt,
            'totalPages' => (int) ceil($totalRow->cnt / $pageSize),
            'summary' => [
                'totalAmount' => (float) $totalRow->total,
                'paidAmount' => (float) $totalRow->paid,
                'dueAmount' => (float) $totalRow->due,
            ],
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
