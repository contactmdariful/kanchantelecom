<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "transactions";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "account_id",
        "type",
        "amount",
        "reference_type",
        "reference_id",
        "description",
        "date",
        "created_at",
        "note",
        "status",
        "void_reason",
        "voided_by",
        "voided_at",
        "edited_at",
        "edit_count",
        "reversal_of",
        "created_by"
    ];

    protected $casts = [
        "amount" => "decimal:2",
        "date" => "date",
        "created_at" => "datetime",
        "voided_at" => "datetime",
        "edited_at" => "datetime"
    ];

    public function account()
    {
        return $this->belongsTo(Account::class, "account_id");
    }

    public function reversalOf()
    {
        return $this->belongsTo(Transaction::class, "reversal_of");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
