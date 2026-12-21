<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PersonalLedgerPerson extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "personal_ledger_people";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "name",
        "phone",
        "address",
        "notes",
        "status",
        "current_balance",
        "created_by",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "current_balance" => "decimal:2",
        "created_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
