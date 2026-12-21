<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsAutomationRule extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "sms_automation_rules";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "rule_type",
        "is_enabled",
        "trigger_days",
        "repeat_days",
        "stop_when_paid",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "is_enabled" => "boolean",
        "stop_when_paid" => "boolean",
        "created_at" => "datetime",
        "updated_at" => "datetime",
        "trigger_days" => "integer",
        "repeat_days" => "integer",
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
