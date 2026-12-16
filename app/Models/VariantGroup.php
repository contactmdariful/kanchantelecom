<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VariantGroup extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "variant_groups";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "product_id",
        "ram",
        "storage",
        "version",
        "capacity",
        "purchase_price",
        "selling_price",
        "offer_price",
        "sku_suffix",
        "is_official",
        "created_at"
    ];

    protected $casts = [
        "purchase_price" => "decimal:2",
        "selling_price" => "decimal:2",
        "offer_price" => "decimal:2",
        "is_official" => "boolean",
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
}
