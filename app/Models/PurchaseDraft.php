<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseDraft extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "purchase_drafts";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    use \App\Models\Concerns\DefaultsBdDate;
    protected array $bdDateColumns = ['date'];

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
        "date" => "date:Y-m-d",
        "payload" => "array",
        "total_amount" => "decimal:2",
        "created_at" => "datetime",
        "updated_at" => "datetime",
        "item_count" => "integer",
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
