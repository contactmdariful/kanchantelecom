<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MobileBankingService extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "mobile_banking_services";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    use \App\Models\Concerns\DefaultsBdDate;
    protected array $bdDateColumns = ['date'];

    protected $fillable = [
        "shop_id",
        "service_type",
        "account_id",
        "amount",
        "charge",
        "commission",
        "customer_mobile",
        "txid",
        "date",
        "note",
        "created_by",
        "created_at"
    ];

    protected $casts = [
        "amount" => "decimal:2",
        "charge" => "decimal:2",
        "date" => "date:Y-m-d",
        "created_at" => "datetime"
    ];

    public function account()
    {
        return $this->belongsTo(Account::class, "account_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
