<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryAdjustment extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "inventory_adjustments";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "product_id",
        "direction",
        "reason",
        "quantity",
        "unit_cost",
        "notes",
        "ledger_id",
        "created_by",
        "created_at"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "quantity" => "decimal:3",
        "unit_cost" => "decimal:2",
    ];

    public function ledger()
    {
        return $this->belongsTo(InventoryLedger::class, "ledger_id");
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
