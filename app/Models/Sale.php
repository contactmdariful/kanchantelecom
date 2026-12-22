<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    use \App\Models\Concerns\AssignsBusinessInvoiceNo;
    protected $table = "sales";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    use \App\Models\Concerns\BelongsToShop;

    use \App\Models\Concerns\DefaultsBdDate;
    protected array $bdDateColumns = ['date'];

    protected static function booted(): void
    {
        // Port of trg_sale_financial_math: an invoice whose totals do not add
        // up is never stored.
        static::saving(function ($sale) {
            if ($sale->status === 'cancelled') {
                return;
            }
            $n = fn (string $k) => (float) ($sale->{$k} ?? 0);
            $off = fn (float $a, float $b) => abs($a - $b) > 0.01;
            if ($off($n('total_amount'), $n('subtotal') - $n('discount_amount'))
                || $off($n('due_amount'), $n('total_amount') - $n('paid_amount'))
                || ($n('change_amount') > 0 && $off($n('change_amount'), $n('customer_paid') - $n('paid_amount')))
                || $n('paid_amount') < 0 || $n('due_amount') < 0) {
                throw new \RuntimeException('financial_integrity: invoice amounts do not add up (total, paid, due or change)');
            }
        });

        // Port of trg_sales_resolve_cancelled_dues: a cancelled invoice
        // must not keep showing as customer due.
        static::updated(function ($sale) {
            if ($sale->wasChanged('status') && $sale->status === 'cancelled') {
                Due::withoutGlobalScopes()->where('sale_id', $sale->id)->where('shop_id', $sale->shop_id)
                    ->update(['status' => 'resolved']);
            }
        });
    }

    protected $fillable = [
        "shop_id",
        "customer_id",
        "invoice_no",
        "date",
        "sale_type",
        "status",
        "subtotal",
        "discount_amount",
        "total_amount",
        "paid_amount",
        "due_amount",
        "payment_method",
        "payment_account_id",
        "notes",
        "created_by",
        "created_at",
        "customer_paid",
        "change_amount",
        "business_invoice_no"
    ];

    protected $casts = [
        "date" => "date:Y-m-d",
        "subtotal" => "decimal:2",
        "discount_amount" => "decimal:2",
        "total_amount" => "decimal:2",
        "paid_amount" => "decimal:2",
        "due_amount" => "decimal:2",
        "created_at" => "datetime",
        "customer_paid" => "decimal:2",
        "change_amount" => "decimal:2",
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, "customer_id");
    }

    public function paymentAccount()
    {
        return $this->belongsTo(Account::class, "payment_account_id");
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, "shop_id");
    }
}
