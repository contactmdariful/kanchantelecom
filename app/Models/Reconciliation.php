<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reconciliation extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "reconciliations";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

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
        "date" => "date",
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
