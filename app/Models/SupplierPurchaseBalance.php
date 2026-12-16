<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierPurchaseBalance extends Model
{
    protected $table = "supplier_purchase_balances";
    public $timestamps = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "supplier_id",
        "purchase_total",
        "paid_amount",
        "outstanding_amount",
        "updated_at"
    ];

    protected $casts = [
        "updated_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, "supplier_id");
    }
}
