<?php

namespace App\Services\Inventory;

use App\Models\InventoryLedger;
use App\Models\StockItem;
use Illuminate\Support\Facades\Auth;

/**
 * Port of the Postgres trigger trg_stock_items_ledger: every unit that enters
 * or leaves stock gets a row in the inventory ledger (the stock history).
 * Sales are written by the sale services, so in_stock -> sold is skipped.
 */
class StockUnitLedger
{
    private static bool $muted = false;

    /** For rewrites that replace the ledger rows themselves (purchase edit). */
    public static function muted(callable $callback): mixed
    {
        $previous = self::$muted;
        self::$muted = true;
        try {
            return $callback();
        } finally {
            self::$muted = $previous;
        }
    }

    public static function created(StockItem $unit): void
    {
        if (self::$muted || ($unit->status ?? 'in_stock') !== 'in_stock') {
            return;
        }
        // Units bought with an expiry date are recorded once per lot by the purchase.
        if ($unit->purchase_id && $unit->batch_id) {
            return;
        }
        $unit->purchase_id
            ? self::write($unit, 'purchase', 'purchase', $unit->purchase_id, 1, 0, 'INSERT')
            : self::write($unit, 'opening_stock', 'stock_item', $unit->id, 1, 0, 'INSERT');
    }

    public static function statusChanged(iterable $before, string $new): void
    {
        if (self::$muted) {
            return;
        }
        foreach ($before as $old) {
            $was = $old->status;
            if ($was === $new) {
                continue;
            }
            if ($was === 'in_stock' && $new !== 'sold') {
                $type = match ($new) {
                    'damaged', 'scrapped' => 'damage',
                    'returned' => 'purchase_return',
                    default => 'stock_adjustment',
                };
                [$in, $out] = [0, 1];
            } elseif ($was !== 'in_stock' && $new === 'in_stock') {
                $type = $was === 'sold' ? 'sales_return' : 'stock_adjustment';
                [$in, $out] = [1, 0];
            } else {
                continue;
            }
            $unit = StockItem::withoutShopScope()->find($old->id);
            if ($unit) {
                self::write($unit, $type, 'stock_item', $unit->id, $in, $out, 'UPDATE');
            }
        }
    }

    public static function deleted(iterable $units): void
    {
        if (self::$muted) {
            return;
        }
        foreach ($units as $unit) {
            if ($unit->status === 'in_stock') {
                self::write($unit, 'manual_correction', 'stock_item', $unit->id, 0, 1, 'DELETE');
            }
        }
    }

    /** A ledger row written by a service that knows more than the unit's status. */
    public static function record(StockItem $unit, string $type, string $refType, string $refId, int $in, int $out, string $note): void
    {
        self::write($unit, $type, $refType, $refId, $in, $out, '', $note);
    }

    private static function write(StockItem $unit, string $type, string $refType, string $refId, int $in, int $out, string $op, ?string $note = null): void
    {
        if (! $unit->shop_id || ! $unit->product_id) {
            return;
        }
        $previous = (float) (InventoryLedger::withoutShopScope()
            ->where('shop_id', $unit->shop_id)
            ->where('product_id', $unit->product_id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->value('running_balance') ?? 0);
        $cost = (float) ($unit->cost_price ?? 0);

        InventoryLedger::create([
            'shop_id' => $unit->shop_id,
            'product_id' => $unit->product_id,
            'txn_type' => $type,
            'reference_type' => $refType,
            'reference_id' => $refId,
            'quantity_in' => $in,
            'quantity_out' => $out,
            'running_balance' => $previous + $in - $out,
            'unit_cost' => $cost,
            'total_cost' => $cost * ($in + $out),
            'notes' => $note ?? "auto: stock unit {$op}",
            'created_by' => Auth::id(),
        ]);
    }
}
