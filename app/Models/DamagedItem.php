<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DamagedItem extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "damaged_items";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "stock_item_id",
        "reason",
        "estimated_loss",
        "scrap_value",
        "status",
        "scrapped_date",
        "notes",
        "created_by",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "scrap_value" => "decimal:2",
        "scrapped_date" => "date",
        "created_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }

    public function stockItem()
    {
        return $this->belongsTo(StockItem::class, "stock_item_id");
    }
}
