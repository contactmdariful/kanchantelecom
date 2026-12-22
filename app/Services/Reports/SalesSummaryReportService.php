<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;

/**
 * Faithful port of the real
 * get_erp_sales_report(_shop_id uuid, _from_date date DEFAULT NULL,
 * _to_date date DEFAULT NULL, _customer_id uuid DEFAULT NULL,
 * _user_id uuid DEFAULT NULL, _category_id uuid DEFAULT NULL,
 * _product_type text DEFAULT 'all', _product_id uuid DEFAULT NULL,
 * _payment_status text DEFAULT 'all', _invoice_status text DEFAULT 'all',
 * _search text DEFAULT NULL, _limit integer DEFAULT 50, _offset integer
 * DEFAULT 0, _sort_col text DEFAULT 'date', _sort_dir text DEFAULT 'desc').
 *
 * An earlier version of this service was built against a fictitious
 * signature (shop/date_from/date_to/sale_type/status/customer_id/
 * payment_account_id/search/page/page_size/sort_by/sort_dir) that matches
 * neither the real Postgres function nor the frontend's actual call
 * (src/pages/Sales.tsx sends exactly the `_`-prefixed args above) --
 * discovered via frontend smoke testing, the same way get_sale_items_with_cogs
 * was found to be wrong-wired. Rewritten from the real fetched Postgres
 * source (pg_get_functiondef) to return the exact flat RETURNS TABLE row
 * shape the frontend reads directly off each row (customer_name,
 * sale_items_summary, total_rows, total_invoices, etc. all repeated on
 * every row via the original's CROSS JOIN final_summary), rather than the
 * old {rows,page,pageSize,...} wrapper shape nothing in the frontend reads.
 *
 * MySQL/MariaDB has no FILTER (WHERE ...) clause, so every FILTER aggregate
 * becomes SUM(CASE WHEN cond THEN x ELSE 0 END) / COUNT(CASE WHEN cond THEN
 * 1 END). EXTRACT(EPOCH FROM ts) becomes UNIX_TIMESTAMP(ts). jsonb_agg /
 * jsonb_build_object become JSON_ARRAYAGG / JSON_OBJECT, decoded in PHP.
 * Several sale_items/return_items columns are stored as `text` (not
 * numeric) in this MySQL schema, so arithmetic on them is explicitly cast
 * to DECIMAL to match Postgres's implicit numeric semantics. MariaDB 10.11
 * has no "ASC/DESC NULLS LAST" syntax, so every ORDER BY tier uses the
 * standard `(expr IS NULL), expr ASC|DESC` rewrite of it.
 *
 * Preserved quirks (not "fixed"):
 *  - The summary totals (total_rows/total_invoices/total_gross/...) are only
 *    reachable via a row (CROSS JOIN final_summary onto the filtered sales),
 *    so once every sale is filtered out, the result is zero rows -- not a
 *    zero-valued summary row. The frontend already expects this
 *    (`sales[0]?.total_rows ?? 0`).
 *  - No authorization/membership check on _shop_id at all beyond it being
 *    whatever the caller passes -- SECURITY DEFINER, no RLS-equivalent guard
 *    in the original body. Same permissiveness preserved elsewhere in this
 *    port (see get_sale_items_with_cogs's docblock for the same point).
 *  - An unrecognized _sort_col/_sort_dir doesn't error: every CASE branch
 *    just falls through to NULL, and the final created_at / invoice-number
 *    tiebreakers still produce a stable order, exactly as in the original.
 */
class SalesSummaryReportService
{
    public function run(?string $uid, array $args): array
    {
        $shopId = (string) ($args['shop_id'] ?? '');
        if ($shopId === '') {
            throw new \RuntimeException('_shop_id is required');
        }
        // No membership/role check here by design -- see docblock above.

        $fromDate = $this->nullable($args['from_date'] ?? null);
        $toDate = $this->nullable($args['to_date'] ?? null);
        $customerId = $this->nullable($args['customer_id'] ?? null);
        $userId = $this->nullable($args['user_id'] ?? null);
        $categoryId = $this->nullable($args['category_id'] ?? null);
        $productType = $this->nullable($args['product_type'] ?? 'all');
        $productId = $this->nullable($args['product_id'] ?? null);
        $paymentStatus = (string) ($args['payment_status'] ?? 'all');
        $invoiceStatus = (string) ($args['invoice_status'] ?? 'all');
        $search = $this->nullable($args['search'] ?? null);
        $limit = max(1, min(500, (int) ($args['limit'] ?? 50)));
        $offset = max(0, (int) ($args['offset'] ?? 0));
        $sortCol = (string) ($args['sort_col'] ?? 'date');
        $sortDir = strtolower((string) ($args['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        $searchTerm = $search === null ? null : '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';

        $sql = <<<'SQL'
        WITH filtered_sales_ids AS (
            SELECT DISTINCT s.id AS sid
            FROM sales s
            LEFT JOIN sale_items si ON s.id = si.sale_id
            LEFT JOIN products p ON si.product_id = p.id
            LEFT JOIN customers c ON s.customer_id = c.id
            WHERE s.shop_id = :shop_id
              AND (:from_date_1 IS NULL OR s.date >= :from_date_2)
              AND (:to_date_1 IS NULL OR s.date <= :to_date_2)
              AND (:customer_id_1 IS NULL OR s.customer_id = :customer_id_2)
              AND (:user_id_1 IS NULL OR s.created_by = :user_id_2)
              AND (:category_id_1 IS NULL OR p.category_id = :category_id_2)
              AND (:product_type_1 IS NULL OR :product_type_2 = 'all' OR p.product_type = :product_type_3)
              AND (:product_id_1 IS NULL OR si.product_id = :product_id_2)
              AND (:invoice_status_1 = 'all' OR s.status = :invoice_status_2)
              AND (
                    :payment_status_1 = 'all'
                 OR (:payment_status_2 = 'paid' AND s.paid_amount >= s.total_amount AND s.total_amount > 0)
                 OR (:payment_status_3 = 'partial' AND s.paid_amount > 0 AND s.paid_amount < s.total_amount)
                 OR (:payment_status_4 = 'due' AND s.paid_amount = 0 AND s.total_amount > 0)
              )
              AND (
                    :search_1 IS NULL
                 OR s.invoice_no LIKE :search_2
                 OR s.business_invoice_no LIKE :search_3
                 OR c.name LIKE :search_4
                 OR c.phone LIKE :search_5
                 OR (si.id IS NOT NULL AND (
                        EXISTS (
                            SELECT 1 FROM stock_items sti
                            WHERE sti.id = si.stock_item_id
                              AND (sti.imei1 LIKE :search_6 OR sti.imei2 LIKE :search_7 OR sti.serial_number LIKE :search_8)
                        )
                     OR p.name LIKE :search_9
                     OR p.barcode LIKE :search_10
                     OR si.extra_line_label LIKE :search_11
                    ))
              )
        ),
        item_agg AS (
            SELECT
                si.sale_id AS sid,
                COALESCE(SUM(CAST(si.gross_amount AS DECIMAL(18,2))), 0) AS item_gross,
                COALESCE(SUM(CAST(si.discount_amount AS DECIMAL(18,2))), 0) AS item_disc,
                COALESCE(SUM(CAST(si.quantity AS DECIMAL(18,4))), 0) AS item_qty,
                COALESCE(SUM(CAST(si.total_cost AS DECIMAL(18,2))), 0) AS item_cogs,
                COALESCE(SUM(CAST(si.net_amount AS DECIMAL(18,2))), 0) AS item_net
            FROM sale_items si
            JOIN filtered_sales_ids f ON f.sid = si.sale_id
            GROUP BY si.sale_id
        ),
        return_agg AS (
            SELECT
                r.sale_id AS sid,
                COALESCE(SUM(CAST(ri.revenue_reversal AS DECIMAL(18,2))), 0) AS ret_revenue,
                COALESCE(SUM(CAST(ri.cogs_reversal AS DECIMAL(18,2))), 0) AS ret_cogs
            FROM returns r
            JOIN return_items ri ON r.id = ri.return_id
            WHERE r.status = 'completed'
            GROUP BY r.sale_id
        ),
        sale_calc AS (
            SELECT
                s.id AS sid,
                (s.status <> 'cancelled') AS is_active,
                ia.item_gross AS calc_gross,
                ia.item_disc AS calc_discount,
                ia.item_qty AS calc_qty,
                (ia.item_cogs - COALESCE(ra.ret_cogs, 0)) AS calc_cogs,
                (ia.item_net - COALESCE(ra.ret_revenue, 0)) AS calc_net
            FROM filtered_sales_ids fids
            JOIN sales s ON s.id = fids.sid
            LEFT JOIN item_agg ia ON ia.sid = s.id
            LEFT JOIN return_agg ra ON ra.sid = s.id
        ),
        final_summary AS (
            SELECT
                COUNT(CASE WHEN sc.is_active THEN 1 END) AS s_total_invoices,
                COUNT(*) AS s_total_rows,
                COALESCE(SUM(CASE WHEN sc.is_active THEN sc.calc_gross ELSE 0 END), 0) AS s_total_gross,
                COALESCE(SUM(CASE WHEN sc.is_active THEN sc.calc_discount ELSE 0 END), 0) AS s_total_discount,
                COALESCE(SUM(CASE WHEN sc.is_active THEN sc.calc_net ELSE 0 END), 0) AS s_total_net,
                COALESCE(SUM(CASE WHEN sc.is_active THEN s.paid_amount ELSE 0 END), 0) AS s_total_paid,
                COALESCE(SUM(CASE WHEN sc.is_active THEN s.due_amount ELSE 0 END), 0) AS s_total_due,
                COALESCE(SUM(CASE WHEN sc.is_active THEN sc.calc_qty ELSE 0 END), 0) AS s_total_qty,
                COALESCE(SUM(CASE WHEN sc.is_active THEN sc.calc_cogs ELSE 0 END), 0) AS s_total_cogs,
                COALESCE(SUM(CASE WHEN sc.is_active THEN (sc.calc_net - sc.calc_cogs) ELSE 0 END), 0) AS s_total_profit
            FROM sale_calc sc
            JOIN sales s ON s.id = sc.sid
        )
        SELECT
            s.id,
            s.invoice_no,
            s.business_invoice_no,
            s.date,
            s.status,
            s.sale_type,
            sc.calc_gross AS subtotal,
            sc.calc_discount AS discount_amount,
            sc.calc_net AS total_amount,
            s.paid_amount,
            s.due_amount,
            s.customer_paid,
            s.change_amount,
            s.notes,
            s.created_at,
            s.created_by,
            s.customer_id,
            c.name AS customer_name,
            c.phone AS customer_phone,
            pr.full_name AS created_by_name,
            fsum.s_total_invoices AS total_invoices,
            fsum.s_total_qty AS total_qty,
            fsum.s_total_gross AS total_gross,
            fsum.s_total_discount AS total_discount,
            fsum.s_total_net AS total_net,
            fsum.s_total_paid AS total_paid,
            fsum.s_total_due AS total_due,
            fsum.s_total_cogs AS total_cogs,
            fsum.s_total_profit AS total_profit,
            (
                SELECT JSON_ARRAYAGG(JSON_OBJECT(
                    'product_name', COALESCE(NULLIF(si2.product_name, ''), NULLIF(p2.name, ''), NULLIF(si2.extra_line_label, '')),
                    'quantity', CAST(si2.quantity AS DECIMAL(18,4)),
                    'imei', sti2.imei1,
                    'serial', sti2.serial_number,
                    'unit_cost', CAST(si2.unit_cost AS DECIMAL(18,2)),
                    'profit', CAST(si2.profit_amount AS DECIMAL(18,2)),
                    'unit_price', si2.unit_price,
                    'discount', CAST(si2.discount_amount AS DECIMAL(18,2)),
                    'gross_amount', CAST(si2.gross_amount AS DECIMAL(18,2)),
                    'net_amount', CAST(si2.net_amount AS DECIMAL(18,2)),
                    'is_extra_line', si2.is_extra_line = 1,
                    'extra_line_kind', si2.extra_line_kind,
                    'extra_line_label', si2.extra_line_label,
                    'category_name', cat2.name,
                    'product_type', CASE WHEN si2.is_extra_line = 1 THEN COALESCE(si2.extra_line_kind, 'service') ELSE p2.product_type END
                ))
                FROM sale_items si2
                LEFT JOIN products p2 ON si2.product_id = p2.id
                LEFT JOIN categories cat2 ON p2.category_id = cat2.id
                LEFT JOIN stock_items sti2 ON si2.stock_item_id = sti2.id
                WHERE si2.sale_id = s.id
            ) AS sale_items_summary,
            fsum.s_total_rows AS total_rows
        FROM filtered_sales_ids fids
        JOIN sales s ON s.id = fids.sid
        JOIN sale_calc sc ON sc.sid = s.id
        CROSS JOIN final_summary fsum
        LEFT JOIN customers c ON s.customer_id = c.id
        LEFT JOIN profiles pr ON s.created_by = pr.user_id
        ORDER BY
            (CASE WHEN :sort_dir_1 = 'asc'  AND :sort_col_1 = 'date' THEN s.date END) IS NULL,
            (CASE WHEN :sort_dir_1b = 'asc'  AND :sort_col_1b = 'date' THEN s.date END) ASC,
            (CASE WHEN :sort_dir_2 <> 'asc' AND :sort_col_2 = 'date' THEN s.date END) IS NULL,
            (CASE WHEN :sort_dir_2b <> 'asc' AND :sort_col_2b = 'date' THEN s.date END) DESC,
            (CASE WHEN :sort_dir_3 = 'asc' THEN
                CASE :sort_col_3
                    WHEN 'invoice'      THEN CAST(NULLIF(REGEXP_REPLACE(COALESCE(s.business_invoice_no, s.invoice_no, ''), '[^0-9]', ''), '') AS DECIMAL(18,0))
                    WHEN 'total_amount' THEN s.total_amount
                    WHEN 'due_amount'   THEN s.due_amount
                    ELSE UNIX_TIMESTAMP(s.created_at)
                END
            END) IS NULL,
            (CASE WHEN :sort_dir_3b = 'asc' THEN
                CASE :sort_col_3b
                    WHEN 'invoice'      THEN CAST(NULLIF(REGEXP_REPLACE(COALESCE(s.business_invoice_no, s.invoice_no, ''), '[^0-9]', ''), '') AS DECIMAL(18,0))
                    WHEN 'total_amount' THEN s.total_amount
                    WHEN 'due_amount'   THEN s.due_amount
                    ELSE UNIX_TIMESTAMP(s.created_at)
                END
            END) ASC,
            (CASE WHEN :sort_dir_4 <> 'asc' THEN
                CASE :sort_col_4
                    WHEN 'invoice'      THEN CAST(NULLIF(REGEXP_REPLACE(COALESCE(s.business_invoice_no, s.invoice_no, ''), '[^0-9]', ''), '') AS DECIMAL(18,0))
                    WHEN 'total_amount' THEN s.total_amount
                    WHEN 'due_amount'   THEN s.due_amount
                    ELSE UNIX_TIMESTAMP(s.created_at)
                END
            END) IS NULL,
            (CASE WHEN :sort_dir_4b <> 'asc' THEN
                CASE :sort_col_4b
                    WHEN 'invoice'      THEN CAST(NULLIF(REGEXP_REPLACE(COALESCE(s.business_invoice_no, s.invoice_no, ''), '[^0-9]', ''), '') AS DECIMAL(18,0))
                    WHEN 'total_amount' THEN s.total_amount
                    WHEN 'due_amount'   THEN s.due_amount
                    ELSE UNIX_TIMESTAMP(s.created_at)
                END
            END) DESC,
            (CASE WHEN :sort_dir_5 = 'asc'  THEN s.created_at END) IS NULL,
            (CASE WHEN :sort_dir_5b = 'asc'  THEN s.created_at END) ASC,
            (CASE WHEN :sort_dir_6 <> 'asc' THEN s.created_at END) IS NULL,
            (CASE WHEN :sort_dir_6b <> 'asc' THEN s.created_at END) DESC,
            COALESCE(s.business_invoice_no, s.invoice_no)
        SQL;

        // Unique last key so pages never overlap.
        $sql .= ", s.id LIMIT {$limit} OFFSET {$offset}";

        $bindings = [
            'shop_id' => $shopId,
            'from_date_1' => $fromDate, 'from_date_2' => $fromDate,
            'to_date_1' => $toDate, 'to_date_2' => $toDate,
            'customer_id_1' => $customerId, 'customer_id_2' => $customerId,
            'user_id_1' => $userId, 'user_id_2' => $userId,
            'category_id_1' => $categoryId, 'category_id_2' => $categoryId,
            'product_type_1' => $productType, 'product_type_2' => $productType, 'product_type_3' => $productType,
            'product_id_1' => $productId, 'product_id_2' => $productId,
            'invoice_status_1' => $invoiceStatus, 'invoice_status_2' => $invoiceStatus,
            'payment_status_1' => $paymentStatus, 'payment_status_2' => $paymentStatus,
            'payment_status_3' => $paymentStatus, 'payment_status_4' => $paymentStatus,
            'search_1' => $search, 'search_2' => $searchTerm, 'search_3' => $searchTerm,
            'search_4' => $searchTerm, 'search_5' => $searchTerm, 'search_6' => $searchTerm,
            'search_7' => $searchTerm, 'search_8' => $searchTerm, 'search_9' => $searchTerm,
            'search_10' => $searchTerm, 'search_11' => $searchTerm,
            'sort_dir_1' => $sortDir, 'sort_col_1' => $sortCol,
            'sort_dir_1b' => $sortDir, 'sort_col_1b' => $sortCol,
            'sort_dir_2' => $sortDir, 'sort_col_2' => $sortCol,
            'sort_dir_2b' => $sortDir, 'sort_col_2b' => $sortCol,
            'sort_dir_3' => $sortDir, 'sort_col_3' => $sortCol,
            'sort_dir_3b' => $sortDir, 'sort_col_3b' => $sortCol,
            'sort_dir_4' => $sortDir, 'sort_col_4' => $sortCol,
            'sort_dir_4b' => $sortDir, 'sort_col_4b' => $sortCol,
            'sort_dir_5' => $sortDir, 'sort_dir_5b' => $sortDir,
            'sort_dir_6' => $sortDir, 'sort_dir_6b' => $sortDir,
        ];

        $rows = DB::select($sql, $bindings);

        return array_map(function ($row) {
            $row = (array) $row;
            $row['sale_items_summary'] = $row['sale_items_summary'] !== null
                ? json_decode($row['sale_items_summary'], true)
                : [];

            return $row;
        }, $rows);
    }

    private function nullable($value)
    {
        return ($value === '' || $value === null) ? null : $value;
    }
}
