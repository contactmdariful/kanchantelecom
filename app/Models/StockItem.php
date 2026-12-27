<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockItem extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "stock_items";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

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
        "batch_id",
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
        "warranty_start_date" => "date:Y-m-d",
        "warranty_end_date" => "date:Y-m-d",
        "created_at" => "datetime",
        "label_printed_at" => "datetime"
    ];

    protected static function booted(): void
    {
        static::created(fn (self $unit) => \App\Services\Inventory\StockUnitLedger::created($unit));
    }

    public function newEloquentBuilder($query)
    {
        return new \App\Models\Builders\StockItemBuilder($query);
    }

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
