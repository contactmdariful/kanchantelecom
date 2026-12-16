<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductCodeCounter extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "product_code_counters";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "next_value"
    ];

    protected $casts = [
        
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
