<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierPayment extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "supplier_payments";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "purchase_id",
        "supplier_id",
        "account_id",
        "amount",
        "date",
        "note",
        "created_by",
        "created_at"
    ];

    protected $casts = [
        "amount" => "decimal:2",
        "date" => "date",
        "created_at" => "datetime"
    ];

    public function account()
    {
        return $this->belongsTo(Account::class, "account_id");
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class, "purchase_id");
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
