<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseReturn extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "purchase_returns";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "return_number",
        "supplier_id",
        "grn_id",
        "reason",
        "status",
        "total_amount",
        "created_by",
        "created_at",
        "updated_at",
        "purchase_id",
        "deleted_at",
        "deleted_by",
        "settlement_type",
        "refund_account_id",
        "return_value",
        "replacement_value",
        "net_adjustment",
        "credit_applied",
        "cash_refund_amount",
        "notes",
        "posted_at",
        "cancelled_at",
        "cancelled_by",
        "idempotency_key"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "updated_at" => "datetime",
        "deleted_at" => "datetime",
        "posted_at" => "datetime",
        "cancelled_at" => "datetime",
        "total_amount" => "decimal:2",
        "return_value" => "decimal:2",
        "replacement_value" => "decimal:2",
        "net_adjustment" => "decimal:2",
        "credit_applied" => "decimal:2",
        "cash_refund_amount" => "decimal:2",
    ];

    public function grn()
    {
        return $this->belongsTo(GoodsReceipt::class, "grn_id");
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class, "purchase_id");
    }

    public function refundAccount()
    {
        return $this->belongsTo(Account::class, "refund_account_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, "supplier_id");
    }
}
