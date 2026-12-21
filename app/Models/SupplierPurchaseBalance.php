<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierPurchaseBalance extends Model
{
    protected $table = "supplier_purchase_balances";
    public $timestamps = false;

    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "supplier_id",
        "purchase_total",
        "paid_amount",
        "outstanding_amount",
        "updated_at"
    ];

    protected $casts = [
        "updated_at" => "datetime",
        "purchase_total" => "decimal:2",
        "paid_amount" => "decimal:2",
        "outstanding_amount" => "decimal:2",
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
