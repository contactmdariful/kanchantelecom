<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GlobalRole extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "global_roles";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;


    protected $fillable = [
        "user_id",
        "role",
        "created_at"
    ];

    protected $casts = [
        "created_at" => "datetime"
    ];


}
