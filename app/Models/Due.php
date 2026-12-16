<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Due extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "dues";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "customer_id",
        "sale_id",
        "total_amount",
        "paid_amount",
        "remaining_amount",
        "status",
        "created_at"
    ];

    protected $casts = [
        "total_amount" => "decimal:2",
        "paid_amount" => "decimal:2",
        "remaining_amount" => "decimal:2",
        "created_at" => "datetime"
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, "customer_id");
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class, "sale_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
