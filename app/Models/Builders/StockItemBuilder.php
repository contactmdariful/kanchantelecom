<?php

namespace App\Models\Builders;

use App\Services\Inventory\StockUnitLedger;
use Illuminate\Database\Eloquent\Builder;

/**
 * Status changes and deletes of physical units go through here, including
 * bulk builder writes that never fire model events.
 */
class StockItemBuilder extends Builder
{
    public function update(array $values)
    {
        if (! array_key_exists('status', $values)) {
            return parent::update($values);
        }

        $before = (clone $this)->get(['id', 'status']);
        $affected = parent::update($values);
        StockUnitLedger::statusChanged($before, (string) $values['status']);

        return $affected;
    }

    public function delete()
    {
        $units = (clone $this)->get(['id', 'shop_id', 'product_id', 'status', 'cost_price']);
        $affected = parent::delete();
        StockUnitLedger::deleted($units);

        return $affected;
    }
}
