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

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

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
