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

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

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
        "updated_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
