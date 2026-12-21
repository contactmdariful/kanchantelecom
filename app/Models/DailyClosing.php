<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyClosing extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "daily_closings";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected $fillable = [
        "shop_id",
        "closing_no",
        "date",
        "account_id",
        "opening_balance",
        "inflow",
        "outflow",
        "closing_balance",
        "cash_sales",
        "online_sales",
        "total_sales",
        "total_due_collected",
        "total_inst_collected",
        "total_expenses",
        "total_refunds",
        "payment_breakdown",
        "account_breakdown",
        "locked_at",
        "locked_by",
        "notes",
        "created_at"
    ];

    protected $casts = [
        "date" => "date:Y-m-d",
        "opening_balance" => "decimal:2",
        "closing_balance" => "decimal:2",
        "total_sales" => "decimal:2",
        "total_due_collected" => "decimal:2",
        "total_inst_collected" => "decimal:2",
        "total_expenses" => "decimal:2",
        "total_refunds" => "decimal:2",
        "payment_breakdown" => "array",
        "account_breakdown" => "array",
        "locked_at" => "datetime",
        "created_at" => "datetime"
    ];

    public function account()
    {
        return $this->belongsTo(Account::class, "account_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
