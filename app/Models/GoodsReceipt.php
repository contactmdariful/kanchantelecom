<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoodsReceipt extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "goods_receipts";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    use \App\Models\Concerns\DefaultsBdDate;
    protected array $bdDateColumns = ['receive_date'];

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
        "receive_date" => "date:Y-m-d",
        "created_at" => "datetime",
        "updated_at" => "datetime",
        "subtotal" => "decimal:2",
        "landed_cost_total" => "decimal:2",
        "grand_total" => "decimal:2",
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
