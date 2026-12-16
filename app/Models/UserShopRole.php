<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserShopRole extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "user_shop_roles";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // Phase 2 note: part of the authorization system itself (read by
    // Authz::hasRole/hasShopRole/isShopMember), and its real access rule
    // ("a user may read their own role rows in every shop they belong to,
    // not just the active one") is wider than the blanket current-shop
    // scope, so it intentionally does NOT get BelongsToShop applied.

    protected $fillable = [
        "user_id",
        "shop_id",
        "role",
        "status",
        "created_at",
        "updated_at",
        "template_id",
        "assigned_by"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }

    public function template()
    {
        return $this->belongsTo(ShopRoleTemplate::class, "template_id");
    }
}
