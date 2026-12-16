<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "customers";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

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
        "is_system" => "boolean"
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
