<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Profile extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "profiles";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;


    protected $fillable = [
        "user_id",
        "full_name",
        "phone",
        "avatar_url",
        "created_at",
        "updated_at",
        "status",
        "email",
        "address",
        "must_change_password",
        "last_login_at",
        "password_changed_at"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "updated_at" => "datetime",
        "must_change_password" => "boolean",
        "last_login_at" => "datetime",
        "password_changed_at" => "datetime"
    ];


}
