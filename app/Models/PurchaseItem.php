<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseItem extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "purchase_items";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected static function booted(): void
    {
        // Port of purchase_items_set_subtotal().
        static::saving(function ($i) {
            $i->subtotal = (float) $i->quantity * (float) $i->unit_cost - (float) $i->discount + (float) $i->tax;
        });
    }

    protected $fillable = [
        "shop_id",
        "purchase_id",
        "product_id",
        "batch_id",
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
        "created_at" => "datetime",
        "quantity" => "integer",
        "discount" => "decimal:2",
        "tax" => "decimal:2",
        "subtotal" => "decimal:2",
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
