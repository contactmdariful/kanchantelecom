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
        "created_at",
        "claim_no", "sale_id", "sale_item_id", "product_id", "customer_name", "customer_phone",
        "condition_note", "accessories", "promised_date", "supplier_id", "sent_date", "company_reference",
        "expected_date", "outcome", "replacement_note", "replacement_stock_item_id", "company_charge",
        "customer_charge", "delivered_date", "history"
    ];

    protected $casts = [
        "claim_date" => "date:Y-m-d",
        "resolved_date" => "date:Y-m-d",
        "received_date" => "date:Y-m-d",
        "repair_cost" => "decimal:2",
        "company_charge" => "decimal:2",
        "customer_charge" => "decimal:2",
        "history" => "array",
        "promised_date" => "date:Y-m-d",
        "sent_date" => "date:Y-m-d",
        "expected_date" => "date:Y-m-d",
        "delivered_date" => "date:Y-m-d",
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
