<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WelcomeEmail extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "welcome_emails";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "user_id",
        "recipient_email",
        "recipient_name",
        "shop_name",
        "login_url",
        "temp_password",
        "status",
        "error",
        "created_at",
        "sent_at",
        "expires_at",
        "channel",
        "sent_count",
        "last_sent_at",
        "accepted_at",
        "cancelled_at",
        "cancelled_by"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "sent_at" => "datetime",
        "expires_at" => "datetime",
        "last_sent_at" => "datetime",
        "accepted_at" => "datetime",
        "cancelled_at" => "datetime",
        "sent_count" => "integer",
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
