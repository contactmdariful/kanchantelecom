<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "suppliers";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "name",
        "company_name",
        "phone",
        "address",
        "product_type",
        "notes",
        "created_at",
        "category_id",
        "email",
        "payment_terms",
        "payment_terms_days",
        "opening_balance",
        "status",
        "archived_at",
        "archived_by",
        "updated_at"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "archived_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function category()
    {
        return $this->belongsTo(SupplierCategory::class, "category_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
