<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExportHistory extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "export_history";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "user_id",
        "export_type",
        "format",
        "filename",
        "from_date",
        "to_date",
        "row_count",
        "metadata",
        "created_at"
    ];

    protected $casts = [
        "from_date" => "date:Y-m-d",
        "to_date" => "date:Y-m-d",
        "metadata" => "array",
        "created_at" => "datetime",
        "row_count" => "integer",
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
