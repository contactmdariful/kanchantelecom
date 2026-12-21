<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "sale_items";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "sale_id",
        "product_id",
        "variant_id",
        "stock_item_id",
        "quantity",
        "unit_price",
        "discount",
        "total",
        "is_extra_line",
        "extra_line_label",
        "created_at",
        "extra_line_kind",
        "extra_line_cost",
        "calculation_source",
        "product_name",
        "unit_cost",
        "total_cost",
        "gross_amount",
        "discount_amount",
        "net_amount",
        "profit_amount",
        "cost_status"
    ];

    protected $casts = [
        "unit_price" => "decimal:2",
        "discount" => "decimal:2",
        "total" => "decimal:2",
        "is_extra_line" => "boolean",
        "created_at" => "datetime",
        "quantity" => "integer",
        "extra_line_cost" => "decimal:2",
        "unit_cost" => "decimal:2",
        "total_cost" => "decimal:2",
        "gross_amount" => "decimal:2",
        "discount_amount" => "decimal:2",
        "net_amount" => "decimal:2",
        "profit_amount" => "decimal:2",
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, "product_id");
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class, "sale_id");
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
