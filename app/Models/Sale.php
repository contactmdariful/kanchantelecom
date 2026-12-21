<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    use \App\Models\Concerns\AssignsBusinessInvoiceNo;
    protected $table = "sales";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "customer_id",
        "invoice_no",
        "date",
        "sale_type",
        "status",
        "subtotal",
        "discount_amount",
        "total_amount",
        "paid_amount",
        "due_amount",
        "payment_method",
        "payment_account_id",
        "notes",
        "created_by",
        "created_at",
        "customer_paid",
        "change_amount",
        "business_invoice_no"
    ];

    protected $casts = [
        "date" => "date:Y-m-d",
        "subtotal" => "decimal:2",
        "discount_amount" => "decimal:2",
        "total_amount" => "decimal:2",
        "paid_amount" => "decimal:2",
        "due_amount" => "decimal:2",
        "created_at" => "datetime",
        "customer_paid" => "decimal:2",
        "change_amount" => "decimal:2",
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, "customer_id");
    }

    public function paymentAccount()
    {
        return $this->belongsTo(Account::class, "payment_account_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
