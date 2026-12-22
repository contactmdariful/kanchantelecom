<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reconciliation extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "reconciliations";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    use \App\Models\Concerns\DefaultsBdDate;
    protected array $bdDateColumns = ['date'];

    protected $fillable = [
        "shop_id",
        "account_id",
        "date",
        "system_balance",
        "actual_balance",
        "difference",
        "adjustment_type",
        "note",
        "status",
        "adjusted_by",
        "created_by",
        "created_at"
    ];

    protected $casts = [
        "date" => "date:Y-m-d",
        "system_balance" => "decimal:2",
        "actual_balance" => "decimal:2",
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
