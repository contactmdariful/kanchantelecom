<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WarrantyClaim extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "warranty_claims";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    use \App\Models\Concerns\DefaultsBdDate;
    protected array $bdDateColumns = ['claim_date'];

    protected $fillable = [
        "shop_id",
        "stock_item_id",
        "customer_id",
        "claim_date",
        "issue_description",
        "resolution",
        "status",
        "resolved_date",
        "notes",
        "service_center",
        "received_date",
        "repair_cost",
        "created_by",
        "created_at"
    ];

    protected $casts = [
        "claim_date" => "date:Y-m-d",
        "resolved_date" => "date:Y-m-d",
        "received_date" => "date:Y-m-d",
        "repair_cost" => "decimal:2",
        "created_at" => "datetime"
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, "customer_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }

    public function stockItem()
    {
        return $this->belongsTo(StockItem::class, "stock_item_id");
    }
}
