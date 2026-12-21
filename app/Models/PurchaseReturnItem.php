<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseReturnItem extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "purchase_return_items";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;


    protected $fillable = [
        "return_id",
        "product_id",
        "quantity",
        "unit_cost",
        "batch_id",
        "serial_id",
        "ledger_id",
        "created_at",
        "purchase_item_id",
        "source_purchase_id",
        "stock_item_id",
        "variant_id",
        "condition"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "quantity" => "decimal:3",
        "unit_cost" => "decimal:2",
    ];

    public function batch()
    {
        return $this->belongsTo(InventoryBatch::class, "batch_id");
    }

    public function ledger()
    {
        return $this->belongsTo(InventoryLedger::class, "ledger_id");
    }

    public function product()
    {
        return $this->belongsTo(Product::class, "product_id");
    }

    public function purchaseItem()
    {
        return $this->belongsTo(PurchaseItem::class, "purchase_item_id");
    }

    public function return()
    {
        return $this->belongsTo(PurchaseReturn::class, "return_id");
    }

    public function serial()
    {
        return $this->belongsTo(InventorySerial::class, "serial_id");
    }

    public function sourcePurchase()
    {
        return $this->belongsTo(Purchase::class, "source_purchase_id");
    }

    public function stockItem()
    {
        return $this->belongsTo(StockItem::class, "stock_item_id");
    }
}
