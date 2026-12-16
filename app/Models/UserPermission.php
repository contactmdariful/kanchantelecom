<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserPermission extends Model
{
    protected $table = "user_permissions";
    public $timestamps = false;

    // Composite primary key (permission_key, shop_id, user_id) -- Eloquent
    // has no first-class composite-PK support, so there is no single
    // primaryKey here; query via where()/first(), not find().
    protected $primaryKey = null;
    public $incrementing = false;

    // Phase 2 note: like user_active_shop, this table IS the authorization
    // system (read by Authz::hasPermission()), so it intentionally does
    // NOT get the blanket BelongsToShop shop-isolation scope.

    protected $fillable = [
        "user_id",
        "shop_id",
        "permission_key",
        "granted",
        "created_at"
    ];

    protected $casts = [
        "granted" => "boolean",
        "created_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
