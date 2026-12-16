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

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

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
        "updated_at" => "datetime"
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
