<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "suppliers";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "name",
        "company_name",
        "phone",
        "address",
        "product_type",
        "notes",
        "created_at",
        "category_id",
        "email",
        "payment_terms",
        "payment_terms_days",
        "opening_balance",
        "status",
        "archived_at",
        "archived_by",
        "updated_at"
    ];

    protected $casts = [
        "created_at" => "datetime",
        "archived_at" => "datetime",
        "updated_at" => "datetime",
        "payment_terms_days" => "integer",
        "opening_balance" => "decimal:2",
    ];

    public function category()
    {
        return $this->belongsTo(SupplierCategory::class, "category_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
