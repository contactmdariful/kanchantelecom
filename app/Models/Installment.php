<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Installment extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "installments";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    use \App\Models\Concerns\DefaultsBdDate;
    protected array $bdDateColumns = ['start_date'];

    protected $fillable = [
        "shop_id",
        "customer_id",
        "sale_id",
        "total_amount",
        "down_payment",
        "remaining_amount",
        "installment_count",
        "monthly_amount",
        "start_date",
        "end_date",
        "guarantor_name",
        "guarantor_phone",
        "guarantor_nid",
        "guarantor_address",
        "status",
        "created_at"
    ];

    protected $casts = [
        "total_amount" => "decimal:2",
        "remaining_amount" => "decimal:2",
        "monthly_amount" => "decimal:2",
        "start_date" => "date:Y-m-d",
        "end_date" => "date:Y-m-d",
        "created_at" => "datetime",
        "installment_count" => "integer",
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, "customer_id");
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class, "sale_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
