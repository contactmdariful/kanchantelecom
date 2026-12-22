<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OpeningStock extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "opening_stock";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    use \App\Models\Concerns\DefaultsBdDate;
    protected array $bdDateColumns = ['opening_date'];

    protected $fillable = [
        "shop_id",
        "product_id",
        "opening_quantity",
        "opening_unit_cost",
        "opening_date",
        "notes",
        "ledger_id",
        "created_by",
        "created_at"
    ];

    protected $casts = [
        "opening_date" => "date:Y-m-d",
        "created_at" => "datetime",
        "opening_quantity" => "decimal:3",
        "opening_unit_cost" => "decimal:2",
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
