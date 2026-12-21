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

    use \App\Models\Concerns\BelongsToShop;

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
        "new_openings" => "array",
        "manual_count" => "integer",
        "recon_count" => "integer",
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
