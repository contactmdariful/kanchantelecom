<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Read-only port of the Postgres view v_batch_expiry_status. */
class BatchExpiryStatusView extends Model
{
    use BelongsToShop;

    protected $table = "v_batch_expiry_status";

    protected $primaryKey = 'batch_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $casts = [
        'unit_cost' => 'float', 'quantity_received' => 'float', 'quantity_on_hand' => 'float',
        'stock_value' => 'float', 'days_remaining' => 'integer', 'alert_days' => 'integer',
        'return_window_days' => 'integer',
    ];

    public function newQuery()
    {
        // Business date is Asia/Dhaka; passed as a literal built by the app.
        $today = now('Asia/Dhaka')->toDateString();
        $sql = <<<SQL
            SELECT b.id AS batch_id, b.shop_id, b.product_id, b.batch_number, b.manufacturing_date,
                   b.expiry_date, b.unit_cost, b.quantity_received,
                   COALESCE(l.qty, 0) AS quantity_on_hand,
                   COALESCE(l.qty, 0) * b.unit_cost AS stock_value,
                   DATEDIFF(b.expiry_date, '{$today}') AS days_remaining,
                   GREATEST(COALESCE(p.expiry_alert_days, 30), COALESCE(ss.default_expiry_alert_days, 30)) AS alert_days,
                   COALESCE(p.supplier_return_window_days, ss.default_supplier_return_window_days, 7) AS return_window_days,
                   CASE
                     WHEN b.expiry_date < '{$today}' THEN 'expired'
                     WHEN DATEDIFF(b.expiry_date, '{$today}') <= COALESCE(p.supplier_return_window_days, ss.default_supplier_return_window_days, 7) THEN 'return_now'
                     WHEN DATEDIFF(b.expiry_date, '{$today}') <= GREATEST(COALESCE(p.expiry_alert_days, 30), COALESCE(ss.default_expiry_alert_days, 30)) THEN 'nearing_expiry'
                     ELSE 'fresh'
                   END AS status
            FROM inventory_batches b
            JOIN products p ON p.id = b.product_id AND p.has_expiry = 1
            LEFT JOIN shop_settings ss ON ss.shop_id = b.shop_id
            LEFT JOIN (SELECT batch_id, SUM(quantity_in - quantity_out) AS qty FROM inventory_ledger GROUP BY batch_id) l
                   ON l.batch_id = b.id
            WHERE b.expiry_date IS NOT NULL AND b.status = 'active'
            SQL;

        return parent::newQuery()->fromSub(DB::query()->fromRaw("({$sql}) as s")->select('*'), $this->table);
    }
}
