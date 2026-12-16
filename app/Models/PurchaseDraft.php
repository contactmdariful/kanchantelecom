<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseDraft extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "purchase_drafts";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "created_by",
        "title",
        "supplier_id",
        "reference_no",
        "date",
        "notes",
        "payload",
        "item_count",
        "total_amount",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "date" => "date",
        "payload" => "array",
        "total_amount" => "decimal:2",
        "created_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
