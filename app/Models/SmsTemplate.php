<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsTemplate extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "sms_templates";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "template_type",
        "title",
        "body",
        "language",
        "is_enabled",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "is_enabled" => "boolean",
        "created_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
