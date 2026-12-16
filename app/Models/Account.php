<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "accounts";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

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
        "opening_date" => "date",
        "current_balance" => "decimal:2",
        "created_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
