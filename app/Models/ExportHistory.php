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

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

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
        "from_date" => "date",
        "to_date" => "date",
        "metadata" => "array",
        "created_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
