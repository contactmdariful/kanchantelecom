<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsSetting extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "sms_settings";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "is_enabled",
        "provider_name",
        "api_base_url",
        "api_key",
        "sender_id",
        "default_country_code",
        "low_balance_threshold",
        "updated_at",
        "created_at"
    ];

    protected $casts = [
        "is_enabled" => "boolean",
        "low_balance_threshold" => "decimal:2",
        "updated_at" => "datetime",
        "created_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
