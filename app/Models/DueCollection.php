<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DueCollection extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "due_collections";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "due_id",
        "amount",
        "date",
        "account_id",
        "note",
        "created_by",
        "created_at",
        "resolution_type"
    ];

    protected $casts = [
        "amount" => "decimal:2",
        "date" => "date",
        "created_at" => "datetime"
    ];

    public function account()
    {
        return $this->belongsTo(Account::class, "account_id");
    }

    public function due()
    {
        return $this->belongsTo(Due::class, "due_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
