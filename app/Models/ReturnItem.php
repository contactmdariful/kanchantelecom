<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Maps to the `return_items` table (public.return_items in the original
 * schema). Named ReturnItem rather than a literal "Return"-prefixed name
 * to stay consistent with SalesReturn, which maps to the `returns` table
 * for the same reason: `Return` on its own is a reserved word and cannot
 * be used as a PHP class name.
 */
class ReturnItem extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    use \App\Models\Concerns\SerializesDecimalsAsNumbers;
    protected $table = "return_items";
    public $timestamps = false;
    protected $keyType = "string";
    public $incrementing = false;

    protected static function booted(): void
    {
        // Port of trg_return_item_no_double_return().
        static::creating(function ($item) {
            if (! $item->stock_item_id) {
                return;
            }
            if (\Illuminate\Support\Facades\DB::table('warranty_claims')->where('stock_item_id', $item->stock_item_id)
                ->whereIn('status', ['service_pending', 'sent_to_service', 'received_from_service'])->exists()) {
                throw new \RuntimeException('This item has an open warranty claim. Finish or cancel the claim first.');
            }
            $already = static::where('stock_item_id', $item->stock_item_id)
                ->where('sale_item_id', $item->sale_item_id)
                ->where('return_id', '!=', $item->return_id)
                ->whereIn('return_id', SalesReturn::withoutGlobalScopes()
                    ->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', false))
                    ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['voided', 'cancelled']))
                    ->select('id'))
                ->exists();
            if ($already) {
                throw new \RuntimeException('This item was already returned (damaged items cannot be returned again)');
            }
        });

        // Port of trg_return_item_damage_record().
        static::created(function ($item) {
            if (! in_array($item->condition, ['damaged', 'scrap'], true) || ! $item->stock_item_id) {
                return;
            }
            if (DamagedItem::withoutGlobalScopes()->where('stock_item_id', $item->stock_item_id)->exists()) {
                return;
            }
            $return = SalesReturn::withoutGlobalScopes()->find($item->return_id);
            DamagedItem::create([
                'shop_id' => $return->shop_id,
                'stock_item_id' => $item->stock_item_id,
                'reason' => "Customer return ({$item->condition})",
                'estimated_loss' => (float) $item->original_unit_cost * (float) ($item->quantity ?: 1),
                'status' => $item->condition === 'scrap' ? 'scrapped' : 'damaged',
                'scrapped_date' => $item->condition === 'scrap' ? now('Asia/Dhaka')->toDateString() : null,
                'notes' => 'Return '.($return->business_return_no ?: $return->id),
                'created_by' => $return->created_by,
            ]);
        });
    }

    protected $fillable = [
        "return_id",
        "stock_item_id",
        "product_id",
        "variant_id",
        "quantity",
        "unit_price",
        "condition",
        "refund_amount",
        "created_at",
        "sale_item_id",
        "return_price",
        "original_unit_cost",
        "original_unit_revenue",
        "cogs_reversal",
        "revenue_reversal",
    ];

    protected $casts = [
        "quantity" => "decimal:2",
        "unit_price" => "decimal:2",
        "refund_amount" => "decimal:2",
        "created_at" => "datetime",
        "return_price" => "decimal:2",
        "original_unit_cost" => "decimal:2",
        "original_unit_revenue" => "decimal:2",
        "cogs_reversal" => "decimal:2",
        "revenue_reversal" => "decimal:2",
    ];

    public function salesReturn()
    {
        return $this->belongsTo(SalesReturn::class, "return_id");
    }

    public function product()
    {
        return $this->belongsTo(Product::class, "product_id");
    }

    public function stockItem()
    {
        return $this->belongsTo(StockItem::class, "stock_item_id");
    }

    public function saleItem()
    {
        return $this->belongsTo(SaleItem::class, "sale_item_id");
    }
}
