<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsLog extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "sms_logs";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "recipient_name",
        "recipient_phone",
        "message_type",
        "message_body",
        "related_module",
        "related_id",
        "status",
        "provider_response",
        "error_message",
        "sent_by",
        "sent_at",
        "created_at"
    ];

    protected $casts = [
        "provider_response" => "array",
        "sent_at" => "datetime",
        "created_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
