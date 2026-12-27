<?php

namespace App\Services\Inventory;

use App\Models\Product;
use Carbon\Carbon;

class ExpiryDates
{
    /**
     * Start date defaults to $defaultStart; a missing expiry date is worked
     * out from the product's shelf life when it has one.
     *
     * @return array{0: string, 1: string} [start, expiry]
     */
    public static function resolve(Product $product, ?string $start, ?string $expiry, string $defaultStart): array
    {
        $start = $start ?: $defaultStart;

        if (! $expiry && $product->shelf_life_value > 0) {
            $from = Carbon::parse($start);
            $n = (int) $product->shelf_life_value;
            $expiry = ($product->shelf_life_unit === 'months' ? $from->addMonthsNoOverflow($n) : $from->addDays($n))->toDateString();
        }
        if (! $expiry) {
            abort(422, "Expiry date is required for \"{$product->name}\": expiry tracking is enabled on this product.");
        }
        if ($expiry < $start) {
            abort(422, "Expiry date of \"{$product->name}\" cannot be before its start date ({$start}).");
        }

        return [$start, $expiry];
    }
}
