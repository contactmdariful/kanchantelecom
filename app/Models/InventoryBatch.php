<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryBatch extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "inventory_batches";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "product_id",
        "batch_number",
        "manufacturing_date",
        "expiry_date",
        "unit_cost",
        "quantity_received",
        "status",
        "notes",
        "created_by",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "manufacturing_date" => "date",
        "expiry_date" => "date",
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
