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

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "next_value"
    ];

    protected $casts = [

        "next_value" => "integer",
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
