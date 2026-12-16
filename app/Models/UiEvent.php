<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UiEvent extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "ui_events";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "user_id",
        "event",
        "props",
        "created_at"
    ];

    protected $casts = [
        "props" => "array",
        "created_at" => "datetime"
    ];


}
