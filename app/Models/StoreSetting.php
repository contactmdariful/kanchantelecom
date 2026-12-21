<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreSetting extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "store_settings";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;


    protected $fillable = [
        "store_name",
        "store_address",
        "store_address_2",
        "phone_1",
        "phone_2",
        "email",
        "logo_url",
        "show_logo",
        "show_warranty_message",
        "show_thank_you",
        "custom_footer",
        "receipt_width",
        "warranty_message",
        "thank_you_message",
        "currency_symbol",
        "low_stock_threshold",
        "default_payment_method",
        "created_at",
        "updated_at",
        "timezone"
    ];

    protected $casts = [
        "show_logo" => "boolean",
        "show_warranty_message" => "boolean",
        "show_thank_you" => "boolean",
        "created_at" => "datetime",
        "updated_at" => "datetime",
        "low_stock_threshold" => "integer",
    ];


}
