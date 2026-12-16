<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseItem extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "purchase_items";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "purchase_id",
        "product_id",
        "variant_id",
        "quantity",
        "unit_cost",
        "total_cost",
        "created_at",
        "discount",
        "tax",
        "subtotal"
    ];

    protected $casts = [
        "unit_cost" => "decimal:2",
        "total_cost" => "decimal:2",
        "created_at" => "datetime"
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, "product_id");
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class, "purchase_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, "variant_id");
    }
}
