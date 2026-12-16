<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoodsReceipt extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "goods_receipts";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "grn_number",
        "po_id",
        "supplier_id",
        "receive_date",
        "notes",
        "status",
        "subtotal",
        "landed_cost_total",
        "grand_total",
        "created_by",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "receive_date" => "date",
        "created_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function po()
    {
        return $this->belongsTo(PurchaseOrder::class, "po_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, "supplier_id");
    }
}
