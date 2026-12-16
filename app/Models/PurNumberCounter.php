<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurNumberCounter extends Model
{
    protected $table = "pur_number_counters";
    public $timestamps = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "kind",
        "next_seq"
    ];

    protected $casts = [
        
    ];


}
