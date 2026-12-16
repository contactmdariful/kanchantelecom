<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductVariant extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "product_variants";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "product_id",
        "variant_group_id",
        "color",
        "ram",
        "storage",
        "version",
        "capacity",
        "is_official",
        "sku_suffix",
        "price_override",
        "purchase_price_override",
        "status",
        "created_at"
    ];

    protected $casts = [
        "is_official" => "boolean",
        "price_override" => "decimal:2",
        "purchase_price_override" => "decimal:2",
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

    public function variantGroup()
    {
        return $this->belongsTo(VariantGroup::class, "variant_group_id");
    }
}
