<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryLedger extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "inventory_ledger";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "product_id",
        "variant_id",
        "batch_id",
        "serial_id",
        "txn_type",
        "reference_type",
        "reference_id",
        "quantity_in",
        "quantity_out",
        "running_balance",
        "unit_cost",
        "total_cost",
        "notes",
        "created_by",
        "created_at"
    ];

    protected $casts = [
        "created_at" => "datetime"
    ];

    public function batch()
    {
        return $this->belongsTo(InventoryBatch::class, "batch_id");
    }

    public function product()
    {
        return $this->belongsTo(Product::class, "product_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
