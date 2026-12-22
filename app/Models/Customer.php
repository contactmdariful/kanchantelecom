<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "customers";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected static function booted(): void
    {
        // Port of protect_system_customer().
        static::updating(function ($c) {
            if ($c->getOriginal('is_system') && $c->isDirty(['is_system', 'shop_id', 'name', 'status'])) {
                throw new \RuntimeException('System customer core fields cannot be modified');
            }
        });
        static::deleting(function ($c) {
            if ($c->is_system) {
                throw new \RuntimeException('System customer cannot be deleted');
            }
        });
    }

    protected $fillable = [
        "shop_id",
        "name",
        "phone",
        "alt_phone",
        "whatsapp",
        "address",
        "nid",
        "customer_type",
        "notes",
        "created_at",
        "group_id",
        "email",
        "credit_limit",
        "opening_balance",
        "status",
        "archived_at",
        "archived_by",
        "updated_at",
        "is_system"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "archived_at" => "datetime",
        "updated_at" => "datetime",
        "is_system" => "boolean",
        "credit_limit" => "decimal:2",
        "opening_balance" => "decimal:2",
    ];

    public function group()
    {
        return $this->belongsTo(CustomerGroup::class, "group_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
