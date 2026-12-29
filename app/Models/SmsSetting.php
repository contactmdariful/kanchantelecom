<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsSetting extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "sms_settings";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "is_enabled",
        "provider_name",
        "api_base_url",
        "api_key",
        "sender_id",
        "default_country_code",
        "low_balance_threshold",
        "display_name",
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
