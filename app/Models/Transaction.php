<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "transactions";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;
    use \App\Models\Concerns\SyncsAccountBalance;

    /**
     * Mirrors the column's own MySQL default ('active'). Eloquent doesn't
     * read a DB-applied default back into the in-memory model after
     * insert, so without this, a Transaction::create() call that omits
     * 'status' would leave $tx->status null in memory -- which would
     * then make SyncsAccountBalance's created-event impact calculation,
     * and any later update()'s getOriginal('status') comparison, see null
     * instead of 'active'. Setting it here keeps the in-memory model
     * consistent with the database from the moment of creation, exactly
     * like Postgres' BEFORE-trigger-resolved NEW.status already is.
     */
    protected $attributes = [
        'status' => 'active',
    ];

    use \App\Models\Concerns\DefaultsBdDate;
    protected array $bdDateColumns = ['date'];

    protected static function booted(): void
    {
        // Port of enforce_transaction_integrity() (amount) and
        // enforce_no_active_txn_on_cancelled_sale().
        static::saving(function ($tx) {
            if ((float) $tx->amount <= 0) {
                throw new \RuntimeException('financial_integrity: ledger amount must be greater than zero');
            }
            if (($tx->status ?? 'active') === 'active'
                && in_array($tx->reference_type, ['sale', 'sale_change'], true)
                && Sale::withoutGlobalScopes()->where('id', $tx->reference_id)->where('status', 'cancelled')->exists()) {
                throw new \RuntimeException('Cannot post an active ledger entry against a cancelled sale');
            }
        });
    }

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
        "date" => "date:Y-m-d",
        "created_at" => "datetime",
        "voided_at" => "datetime",
        "edited_at" => "datetime",
        "edit_count" => "integer",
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
