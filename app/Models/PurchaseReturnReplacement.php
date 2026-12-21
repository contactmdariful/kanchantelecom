<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseReturnReplacement extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "purchase_return_replacements";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;


    protected $fillable = [
        "return_id",
        "return_item_id",
        "product_id",
        "variant_id",
        "quantity",
        "unit_cost",
        "stock_item_id",
        "imei1",
        "serial_number",
        "created_at"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "quantity" => "decimal:3",
        "unit_cost" => "decimal:2",
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, "product_id");
    }

    public function return()
    {
        return $this->belongsTo(PurchaseReturn::class, "return_id");
    }

    public function returnItem()
    {
        return $this->belongsTo(PurchaseReturnItem::class, "return_item_id");
    }

    public function stockItem()
    {
        return $this->belongsTo(StockItem::class, "stock_item_id");
    }
}
