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


    protected static function booted(): void
    {
        // Port of create_walkin_for_new_shop() / on activation.
        static::saved(function ($shop) {
            if ($shop->status !== 'active') {
                return;
            }
            $exists = Customer::withoutGlobalScopes()->where('shop_id', $shop->id)->where('is_system', true)->exists();
            if (! $exists) {
                Customer::create([
                    'shop_id' => $shop->id, 'name' => 'Walk-in Customer', 'phone' => '',
                    'customer_type' => 'walkin', 'is_system' => true, 'status' => 'active',
                    'credit_limit' => 0, 'opening_balance' => 0,
                ]);
            }
        });
    }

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
