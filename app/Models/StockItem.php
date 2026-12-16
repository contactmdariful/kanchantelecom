<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockItem extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "stock_items";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "product_id",
        "variant_id",
        "imei1",
        "imei2",
        "serial_number",
        "barcode",
        "status",
        "purchase_id",
        "sale_id",
        "cost_price",
        "warranty_start_date",
        "warranty_end_date",
        "color",
        "created_at",
        "label_printed_at"
    ];

    protected $casts = [
        "cost_price" => "decimal:2",
        "warranty_start_date" => "date",
        "warranty_end_date" => "date",
        "created_at" => "datetime",
        "label_printed_at" => "datetime"
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, "product_id");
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
