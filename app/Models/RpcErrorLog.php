<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RpcErrorLog extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "rpc_error_logs";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "created_at",
        "rpc_name",
        "step",
        "shop_id",
        "user_id",
        "sqlstate",
        "error_message",
        "error_detail",
        "error_hint",
        "context",
        "payload"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "payload" => "array"
    ];


}
