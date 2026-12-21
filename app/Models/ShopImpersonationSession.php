<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopImpersonationSession extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "shop_impersonation_sessions";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "actor_user_id",
        "started_at",
        "ended_at",
        "duration_seconds",
        "ip",
        "user_agent",
        "reason"
    ];

    protected $casts = [
        "started_at" => "datetime",
        "ended_at" => "datetime",
        "duration_seconds" => "integer",
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
