<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseOrder extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "purchase_orders";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "po_number",
        "supplier_id",
        "order_date",
        "expected_delivery",
        "currency",
        "notes",
        "status",
        "subtotal",
        "discount_total",
        "tax_total",
        "grand_total",
        "approved_by",
        "approved_at",
        "created_by",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "order_date" => "date",
        "expected_delivery" => "date",
        "approved_at" => "datetime",
        "created_at" => "datetime",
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
