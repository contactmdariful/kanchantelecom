<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesReturn extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "returns";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    protected static function booted(): void
    {
        // Port of trg_returns_generate_number().
        static::creating(function ($r) {
            if (empty($r->return_no)) {
                $r->return_no = 'RET-'.now('Asia/Dhaka')->format('Ymd').'-'.substr(str_replace('-', '', (string) \Illuminate\Support\Str::uuid()), 0, 6);
            }
            if (empty($r->business_return_no)) {
                $last = static::withoutGlobalScopes()->where('business_return_no', 'like', 'RET-%')
                    ->lockForUpdate()->pluck('business_return_no')
                    ->map(fn ($n) => (int) substr($n, 4))->max() ?? 0;
                $r->business_return_no = 'RET-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
            }
        });
    }

    protected $fillable = [
        "shop_id",
        "sale_id",
        "stock_item_id",
        "customer_id",
        "return_type",
        "reason",
        "refund_amount",
        "refund_account_id",
        "exchange_stock_item_id",
        "status",
        "notes",
        "created_by",
        "created_at",
        "return_condition",
        "exchange_value",
        "exchange_sale_id",
        "total_return_value",
        "due_adjustment_amount",
        "return_no",
        "is_deleted",
        "deleted_at",
        "business_return_no"
    ];

    protected $casts = [
        "refund_amount" => "decimal:2",
        "created_at" => "datetime",
        "exchange_value" => "decimal:2",
        "total_return_value" => "decimal:2",
        "due_adjustment_amount" => "decimal:2",
        "is_deleted" => "boolean",
        "deleted_at" => "datetime"
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, "customer_id");
    }

    public function exchangeSale()
    {
        return $this->belongsTo(Sale::class, "exchange_sale_id");
    }

    public function exchangeStockItem()
    {
        return $this->belongsTo(StockItem::class, "exchange_stock_item_id");
    }

    public function refundAccount()
    {
        return $this->belongsTo(Account::class, "refund_account_id");
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class, "sale_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }

    public function stockItem()
    {
        return $this->belongsTo(StockItem::class, "stock_item_id");
    }
}
