<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItemStockAllocation extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "sale_item_stock_allocations";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "sale_id",
        "sale_item_id",
        "stock_item_id",
        "unit_cost",
        "created_at"
    ];

    protected $casts = [
        "unit_cost" => "decimal:2",
        "created_at" => "datetime"
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class, "sale_id");
    }

    public function saleItem()
    {
        return $this->belongsTo(SaleItem::class, "sale_item_id");
    }

    public function stockItem()
    {
        return $this->belongsTo(StockItem::class, "stock_item_id");
    }
}
