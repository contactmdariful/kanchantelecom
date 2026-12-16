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

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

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
        "created_at" => "datetime"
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
