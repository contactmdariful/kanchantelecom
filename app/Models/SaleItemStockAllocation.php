<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItemStockAllocation extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "sale_item_stock_allocations";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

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
