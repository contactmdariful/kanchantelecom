<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "sale_items";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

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
        "created_at" => "datetime"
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
