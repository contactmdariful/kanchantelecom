<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesReturnItem extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "return_items";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;


    protected $fillable = [
        "return_id",
        "stock_item_id",
        "product_id",
        "variant_id",
        "quantity",
        "unit_price",
        "condition",
        "refund_amount",
        "created_at",
        "sale_item_id",
        "return_price",
        "original_unit_cost",
        "original_unit_revenue",
        "cogs_reversal",
        "revenue_reversal"
    ];

    protected $casts = [
        "unit_price" => "decimal:2",
        "refund_amount" => "decimal:2",
        "created_at" => "datetime",
        "return_price" => "decimal:2"
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, "product_id");
    }

    public function return()
    {
        return $this->belongsTo(SalesReturn::class, "return_id");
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
