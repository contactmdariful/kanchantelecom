<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoodsReceiptSerial extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "goods_receipt_serials";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;


    protected $fillable = [
        "grn_item_id",
        "serial_id",
        "created_at"
    ];

    protected $casts = [
        "created_at" => "datetime"
    ];

    public function grnItem()
    {
        return $this->belongsTo(GoodsReceiptItem::class, "grn_item_id");
    }

    public function serial()
    {
        return $this->belongsTo(InventorySerial::class, "serial_id");
    }
}
