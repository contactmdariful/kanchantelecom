<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Read-only port of the Postgres view v_inventory_current_stock. */
class InventoryCurrentStockView extends Model
{
    use BelongsToShop;

    protected $table = "v_inventory_current_stock";

    protected $primaryKey = 'product_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $casts = ['available_stock' => 'float', 'avg_unit_cost' => 'float'];

    public function newQuery()
    {
        $sql = <<<'SQL'
            SELECT p.shop_id, p.id AS product_id, p.product_code, p.name, p.sku, p.barcode,
                   p.category_id, p.brand_id, p.status, p.track_stock, p.allow_negative_stock,
                   p.low_stock_limit, p.low_stock_threshold, p.reorder_level,
                   COALESCE(a.cnt, 0) AS available_stock,
                   ROUND(COALESCE(a.avg_cost, 0), 2) AS avg_unit_cost,
                   CASE
                     WHEN COALESCE(a.cnt, 0) <= 0 THEN 'out_of_stock'
                     WHEN COALESCE(p.low_stock_threshold, p.low_stock_limit) IS NOT NULL
                          AND COALESCE(a.cnt, 0) <= COALESCE(p.low_stock_threshold, p.low_stock_limit) THEN 'low_stock'
                     ELSE 'healthy'
                   END AS stock_status
            FROM products p
            LEFT JOIN (
                SELECT product_id, shop_id, COUNT(*) AS cnt, AVG(NULLIF(cost_price, 0)) AS avg_cost
                FROM stock_items WHERE status = 'in_stock'
                GROUP BY product_id, shop_id
            ) a ON a.product_id = p.id AND a.shop_id = p.shop_id
            SQL;

        return parent::newQuery()->fromSub(DB::query()->fromRaw("({$sql}) as s")->select('*'), $this->table);
    }
}
