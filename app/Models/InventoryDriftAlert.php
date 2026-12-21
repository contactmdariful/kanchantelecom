<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryDriftAlert extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "inventory_drift_alerts";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "product_id",
        "received_qty",
        "sold_qty",
        "damaged_qty",
        "returned_qty",
        "expected_on_hand",
        "actual_on_hand",
        "delta",
        "first_detected_at",
        "last_detected_at",
        "resolved_at",
        "resolved_by",
        "resolve_note",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "first_detected_at" => "datetime",
        "last_detected_at" => "datetime",
        "resolved_at" => "datetime",
        "created_at" => "datetime",
        "updated_at" => "datetime",
        "received_qty" => "integer",
        "sold_qty" => "integer",
        "damaged_qty" => "integer",
        "returned_qty" => "integer",
        "expected_on_hand" => "integer",
        "actual_on_hand" => "integer",
        "delta" => "integer",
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
