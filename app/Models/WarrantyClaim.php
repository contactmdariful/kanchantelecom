<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WarrantyClaim extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "warranty_claims";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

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
        "claim_date" => "date",
        "resolved_date" => "date",
        "received_date" => "date",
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
