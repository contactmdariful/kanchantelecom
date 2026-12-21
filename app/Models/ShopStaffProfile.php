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

    use \App\Models\Concerns\BelongsToShop;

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
        "join_date" => "date:Y-m-d",
        "termination_date" => "date:Y-m-d",
        "created_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
