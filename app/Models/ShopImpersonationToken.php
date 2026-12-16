<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopImpersonationToken extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "shop_impersonation_tokens";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "token_hash",
        "shop_id",
        "actor_user_id",
        "reason",
        "expires_at",
        "used_at",
        "session_id",
        "created_at"
    ];

    protected $casts = [
        "expires_at" => "datetime",
        "used_at" => "datetime",
        "created_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
