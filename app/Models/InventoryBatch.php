<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryBatch extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "inventory_batches";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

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
        "manufacturing_date" => "date:Y-m-d",
        "expiry_date" => "date:Y-m-d",
        "created_at" => "datetime",
        "updated_at" => "datetime",
        "unit_cost" => "decimal:2",
        "quantity_received" => "decimal:3",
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
