<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PersonalLedgerPerson extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "personal_ledger_people";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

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
