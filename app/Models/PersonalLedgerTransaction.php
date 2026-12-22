<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PersonalLedgerTransaction extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "personal_ledger_transactions";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    use \App\Models\Concerns\DefaultsBdDate;
    protected array $bdDateColumns = ['date'];

    protected $fillable = [
        "shop_id",
        "person_id",
        "transaction_type",
        "amount",
        "account_id",
        "payment_method",
        "purpose",
        "notes",
        "balance_after",
        "linked_transaction_id",
        "sms_status",
        "attachment_url",
        "status",
        "void_reason",
        "voided_by",
        "date",
        "created_by",
        "created_at",
        "updated_at"
    ];

    protected $casts = [
        "amount" => "decimal:2",
        "balance_after" => "decimal:2",
        "date" => "date:Y-m-d",
        "created_at" => "datetime",
        "updated_at" => "datetime"
    ];

    public function account()
    {
        return $this->belongsTo(Account::class, "account_id");
    }

    public function person()
    {
        return $this->belongsTo(PersonalLedgerPerson::class, "person_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
