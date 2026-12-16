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

    use \App\Models\Concerns\BelongsToShop;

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
