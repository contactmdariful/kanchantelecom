<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopStaffProfile extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "shop_staff_profiles";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "user_id",
        "employee_code",
        "department",
        "designation",
        "join_date",
        "termination_date",
        "notes",
        "status",
        "created_by",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "join_date" => "date",
        "termination_date" => "date",
        "created_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
