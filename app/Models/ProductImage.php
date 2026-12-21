<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductImage extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "product_images";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "product_id",
        "storage_path",
        "is_cover",
        "display_order",
        "created_at",
        "created_by"
    ];

    protected $casts = [
        "is_cover" => "boolean",
        "created_at" => "datetime",
        "display_order" => "integer",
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
