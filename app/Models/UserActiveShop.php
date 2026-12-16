<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserActiveShop extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "user_active_shop";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "updated_at"
    ];

    protected $casts = [
        "updated_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
