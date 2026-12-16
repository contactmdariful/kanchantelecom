<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Shop extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "shops";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;


    protected $fillable = [
        "code",
        "name",
        "logo_url",
        "phone",
        "email",
        "address",
        "status",
        "currency",
        "timezone",
        "business_settings",
        "created_by",
        "created_at",
        "updated_at",
        "is_demo"
    ];

    protected $casts = [
        "business_settings" => "array",
        "created_at" => "datetime",
        "updated_at" => "datetime",
        "is_demo" => "boolean"
    ];


}
