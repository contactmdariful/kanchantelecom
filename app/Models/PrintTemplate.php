<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrintTemplate extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "print_templates";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "kind",
        "name",
        "is_active",
        "is_default",
        "config",
        "created_by",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "is_active" => "boolean",
        "is_default" => "boolean",
        "config" => "array",
        "created_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
