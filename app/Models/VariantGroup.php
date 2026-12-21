<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VariantGroup extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "variant_groups";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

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
