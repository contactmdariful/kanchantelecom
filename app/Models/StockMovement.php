<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "stock_movements";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "stock_item_id",
        "product_id",
        "variant_id",
        "movement_type",
        "quantity",
        "reference_type",
        "reference_id",
        "note",
        "created_by",
        "created_at"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "quantity" => "integer",
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, "product_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }

    public function stockItem()
    {
        return $this->belongsTo(StockItem::class, "stock_item_id");
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, "variant_id");
    }
}
