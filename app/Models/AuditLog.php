<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "audit_logs";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "user_id",
        "action",
        "entity_type",
        "entity_id",
        "details",
        "created_at"
    ];

    protected $casts = [
        "details" => "array",
        "created_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
