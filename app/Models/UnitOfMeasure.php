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

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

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
