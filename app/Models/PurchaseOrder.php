<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseOrder extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "purchase_orders";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    use \App\Models\Concerns\DefaultsBdDate;
    protected array $bdDateColumns = ['order_date'];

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
        "order_date" => "date:Y-m-d",
        "expected_delivery" => "date:Y-m-d",
        "approved_at" => "datetime",
        "created_at" => "datetime",
        "updated_at" => "datetime",
        "subtotal" => "decimal:2",
        "discount_total" => "decimal:2",
        "tax_total" => "decimal:2",
        "grand_total" => "decimal:2",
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
