<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopRoleTemplate extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "shop_role_templates";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "name",
        "description",
        "base_role",
        "capabilities",
        "is_system",
        "created_by",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "capabilities" => "array",
        "is_system" => "boolean",
        "created_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
