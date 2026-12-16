<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UnitOfMeasure extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "units_of_measure";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "code",
        "name",
        "is_builtin",
        "status",
        "archived_at",
        "archived_by",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "is_builtin" => "boolean",
        "archived_at" => "datetime",
        "created_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
