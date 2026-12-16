<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccessDenialLog extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "access_denial_logs";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "occurred_at",
        "user_id",
        "shop_id",
        "source",
        "operation",
        "resource",
        "resource_id",
        "error_code",
        "reason"
    ];

    protected $casts = [
        "occurred_at" => "datetime"
    ];


}
