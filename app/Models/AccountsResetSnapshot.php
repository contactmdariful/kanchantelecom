<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountsResetSnapshot extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    protected $table = "accounts_reset_snapshots";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    // TODO(Phase 2): apply a global scope here that filters by the authenticated user's active shop_id,
    // replacing Postgres RLS. See docs for the shop-isolation design once Phase 2 lands.

    protected $fillable = [
        "shop_id",
        "performed_by",
        "performed_at",
        "accounts_before",
        "transactions_removed",
        "reconciliations_removed",
        "new_openings",
        "manual_count",
        "recon_count",
        "notes"
    ];

    protected $casts = [
        "performed_at" => "datetime",
        "accounts_before" => "array",
        "transactions_removed" => "array",
        "reconciliations_removed" => "array",
        "new_openings" => "array"
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
