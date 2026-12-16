<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseOrderItem extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "purchase_order_items";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;


    protected $fillable = [
        "po_id",
        "product_id",
        "quantity",
        "unit_cost",
        "discount",
        "tax",
        "line_total",
        "quantity_received",
        "created_at"
    ];

    protected $casts = [
        "created_at" => "datetime"
    ];

    public function po()
    {
        return $this->belongsTo(PurchaseOrder::class, "po_id");
    }

    public function product()
    {
        return $this->belongsTo(Product::class, "product_id");
    }
}
