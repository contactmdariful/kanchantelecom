<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Port of the products triggers assign_item_code(), assign_product_code(),
 * enforce_item_code_immutable() and enforce_min_selling_price().
 */
trait AssignsProductCodes
{
    public static function bootAssignsProductCodes(): void
    {
        static::creating(function ($p) {
            // Locking the shop's counter row serialises concurrent inserts.
            DB::table('product_code_counters')->insertOrIgnore(['shop_id' => $p->shop_id, 'next_value' => 1]);
            $next = (int) DB::table('product_code_counters')->where('shop_id', $p->shop_id)->lockForUpdate()->value('next_value');

            if (empty($p->item_code)) {
                $used = array_flip(DB::table('products')->where('shop_id', $p->shop_id)->pluck('item_code')->all());
                $code = 1;
                while (isset($used[$code]) || DB::table('products')->where('item_code', $code)->exists()) {
                    $code++;
                }
                $p->item_code = $code;
            }

            if (empty($p->product_code)) {
                do {
                    $productCode = 'PRD-'.str_pad((string) $next++, 6, '0', STR_PAD_LEFT);
                } while (DB::table('products')->where('shop_id', $p->shop_id)->where('product_code', $productCode)->exists());
                $p->product_code = $productCode;
                DB::table('product_code_counters')->where('shop_id', $p->shop_id)->update(['next_value' => $next]);
            }
        });

        static::updating(function ($p) {
            if ($p->isDirty('item_code') && $p->getOriginal('item_code') !== null) {
                throw new \RuntimeException('item_code is immutable and cannot be modified');
            }
        });

        static::saving(function ($p) {
            $min = (float) $p->min_selling_price;
            if ($min > 0 && $p->selling_price !== null && (float) $p->selling_price < $min) {
                throw new \RuntimeException("Selling price ({$p->selling_price}) cannot be less than minimum selling price ({$p->min_selling_price})");
            }
        });
    }

    public function save(array $options = [])
    {
        return DB::transaction(fn () => parent::save($options));
    }
}
