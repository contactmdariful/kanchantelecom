<?php

namespace App\Services\Db;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Unique indexes of the Postgres database that the MySQL port does not have
 * (partial and expression indexes). Checked only when the value is new or
 * changed, so rows that already exist stay editable.
 */
class UniqueRules
{
    /** table => [index name => [column, only rows with this status or null]] */
    private const RULES = [
        'products' => [
            'uq_products_shop_name_ci' => ['name', null],
            'uq_products_shop_barcode' => ['barcode', null],
            'uq_products_shop_sku' => ['sku', null],
        ],
        'customers' => ['customers_shop_phone_active_idx' => ['phone', 'active']],
        'suppliers' => ['suppliers_shop_phone_active_idx' => ['phone', 'active']],
        'sales' => ['sales_shop_invoice_uk' => ['invoice_no', null]],
    ];

    public static function check(Model $model): void
    {
        foreach (self::RULES[$model->getTable()] ?? [] as $index => [$column, $status]) {
            $value = trim((string) ($model->getAttributes()[$column] ?? ''));
            if ($value === '' || ! $model->shop_id || ($model->exists && ! $model->isDirty($column))) {
                continue;
            }
            if ($status !== null && ($model->getAttributes()['status'] ?? $status) !== $status) {
                continue;
            }
            // The column collation is case-insensitive, like lower() was.
            $taken = DB::table($model->getTable())
                ->where('shop_id', $model->shop_id)
                ->where($column, $value)
                ->when($status !== null, fn ($q) => $q->where('status', $status))
                ->when($model->exists, fn ($q) => $q->where($model->getKeyName(), '!=', $model->getKey()))
                ->exists();
            if ($taken) {
                throw new DuplicateValue("duplicate key value violates unique constraint \"{$index}\" ({$column}: {$value})");
            }
        }
    }
}
