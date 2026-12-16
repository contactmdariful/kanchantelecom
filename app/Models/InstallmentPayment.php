<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InstallmentPayment extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "installment_payments";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "installment_id",
        "amount",
        "date",
        "account_id",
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

    public function installment()
    {
        return $this->belongsTo(Installment::class, "installment_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
