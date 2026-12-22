<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "accounts";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;
    use \App\Models\Concerns\DerivesAccountBalance;

    use \App\Models\Concerns\DefaultsBdDate;
    protected array $bdDateColumns = ['opening_date'];

    protected $fillable = [
        "shop_id",
        "name",
        "account_type",
        "provider_name",
        "account_number",
        "holder_name",
        "opening_balance",
        "opening_date",
        "current_balance",
        "status",
        "notes",
        "created_at"
    ];

    protected $casts = [
        "opening_balance" => "decimal:2",
        "opening_date" => "date:Y-m-d",
        "current_balance" => "decimal:2",
        "created_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class, "account_id");
    }
}
