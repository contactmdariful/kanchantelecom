<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "products";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    use \App\Models\Concerns\AssignsProductCodes;

    protected $fillable = [
        "shop_id",
        "name",
        "category_id",
        "brand_id",
        "model",
        "sku",
        "barcode",
        "product_type",
        "track_type",
        "purchase_price",
        "selling_price",
        "offer_price",
        "warranty_type",
        "warranty_duration_months",
        "low_stock_limit",
        "status",
        "barcode_mode",
        "dual_imei",
        "sim_type",
        "created_at",
        "product_code",
        "short_name",
        "description",
        "qr_code",
        "unit_id",
        "cost_price",
        "msrp",
        "min_selling_price",
        "tax_class",
        "vat_rate",
        "tax_mode",
        "track_stock",
        "allow_negative_stock",
        "reorder_level",
        "tracking_mode",
        "warranty_enabled",
        "warranty_duration",
        "warranty_unit",
        "product_kind",
        "tags",
        "updated_at",
        "has_expiry",
        "expiry_alert_days",
        "shelf_life_value",
        "shelf_life_unit",
        "supplier_return_window_days",
        "item_code",
        "use_manufacturer_barcode",
        "low_stock_threshold"
    ];

    protected $casts = [
        "purchase_price" => "decimal:2",
        "selling_price" => "decimal:2",
        "offer_price" => "decimal:2",
        "dual_imei" => "boolean",
        "created_at" => "datetime",
        "cost_price" => "decimal:2",
        "min_selling_price" => "decimal:2",
        "vat_rate" => "decimal:2",
        "track_stock" => "boolean",
        "allow_negative_stock" => "boolean",
        "warranty_enabled" => "boolean",
        "tags" => "array",
        "updated_at" => "datetime",
        "has_expiry" => "boolean",
        "use_manufacturer_barcode" => "boolean",
        "warranty_duration_months" => "integer",
        "low_stock_limit" => "integer",
        "reorder_level" => "integer",
        "warranty_duration" => "integer",
        "expiry_alert_days" => "integer",
        "shelf_life_value" => "integer",
        "supplier_return_window_days" => "integer",
        "item_code" => "integer",
        "low_stock_threshold" => "integer",
    ];

    public function brand()
    {
        return $this->belongsTo(Brand::class, "brand_id");
    }

    public function category()
    {
        return $this->belongsTo(Category::class, "category_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }

    public function unit()
    {
        return $this->belongsTo(UnitOfMeasure::class, "unit_id");
    }
}
