<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoodsReceiptItem extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "goods_receipt_items";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;


    protected $fillable = [
        "grn_id",
        "po_item_id",
        "product_id",
        "quantity_received",
        "unit_cost",
        "effective_unit_cost",
        "batch_id",
        "ledger_id",
        "created_at"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "quantity_received" => "decimal:3",
        "unit_cost" => "decimal:2",
        "effective_unit_cost" => "decimal:2",
    ];

    public function batch()
    {
        return $this->belongsTo(InventoryBatch::class, "batch_id");
    }

    public function grn()
    {
        return $this->belongsTo(GoodsReceipt::class, "grn_id");
    }

    public function ledger()
    {
        return $this->belongsTo(InventoryLedger::class, "ledger_id");
    }

    public function poItem()
    {
        return $this->belongsTo(PurchaseOrderItem::class, "po_item_id");
    }

    public function product()
    {
        return $this->belongsTo(Product::class, "product_id");
    }
}
