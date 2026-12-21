<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LandedCost extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "landed_costs";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;


    protected $fillable = [
        "grn_id",
        "charge_type",
        "amount",
        "allocation_method",
        "notes",
        "created_by",
        "created_at"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "amount" => "decimal:2",
    ];

    public function grn()
    {
        return $this->belongsTo(GoodsReceipt::class, "grn_id");
    }
}
