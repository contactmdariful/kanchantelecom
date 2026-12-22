<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Purchase extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "purchases";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    use \App\Models\Concerns\DefaultsBdDate;
    protected array $bdDateColumns = ['date'];

    protected $fillable = [
        "shop_id",
        "supplier_id",
        "invoice_no",
        "date",
        "status",
        "total_amount",
        "paid_amount",
        "due_amount",
        "memo_url",
        "notes",
        "created_by",
        "created_at",
        "other_charges",
        "overall_discount",
        "payment_account_id",
        "reference_no",
        "idempotency_key"
    ];

    protected $casts = [
        "date" => "date:Y-m-d",
        "total_amount" => "decimal:2",
        "paid_amount" => "decimal:2",
        "due_amount" => "decimal:2",
        "created_at" => "datetime",
        "other_charges" => "decimal:2",
        "overall_discount" => "decimal:2",
    ];

    public function paymentAccount()
    {
        return $this->belongsTo(Account::class, "payment_account_id");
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
