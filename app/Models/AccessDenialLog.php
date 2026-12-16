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

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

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
