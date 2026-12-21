<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurNumberCounter extends Model
{
    protected $table = "pur_number_counters";
    public $timestamps = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "kind",
        "next_seq"
    ];

    protected $casts = [

        "next_seq" => "integer",
    ];


}
