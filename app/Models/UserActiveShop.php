<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserActiveShop extends Model
{
    // Primary key is user_id itself (one active-shop row per user), not a
    // generated uuid, so no HasUuids here.
    protected $table = "user_active_shop";
    protected $primaryKey = "user_id";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // Phase 2 note: this table is part of the authorization system itself
    // (it is what Authz::currentShopId() reads), so it intentionally does
    // NOT get the blanket BelongsToShop shop-isolation scope applied to
    // ordinary business tables -- see app/Services/Authz.php.

    protected $fillable = [
        "user_id",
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
