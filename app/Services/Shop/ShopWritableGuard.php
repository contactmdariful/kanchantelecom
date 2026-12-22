<?php

namespace App\Services\Shop;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Port of the Postgres trigger enforce_shop_writable: a shop that is not
 * active (suspended, archived) takes no new operational records.
 */
class ShopWritableGuard
{
    private const TABLES = [
        'customer_groups', 'customers', 'daily_closings', 'damaged_items', 'due_collections', 'dues',
        'expenses', 'installment_payments', 'installments', 'mobile_banking_services',
        'personal_ledger_transactions', 'product_images', 'purchases', 'reconciliations', 'returns',
        'sales', 'shop_settings', 'stock_items', 'stock_movements', 'supplier_categories',
        'supplier_payments', 'suppliers', 'transactions', 'units_of_measure', 'warranty_claims',
    ];

    public static function check(Model $model): void
    {
        if (! in_array($model->getTable(), self::TABLES, true) || ! $model->shop_id) {
            return;
        }
        $status = DB::table('shops')->where('id', $model->shop_id)->value('status');
        if ($status !== null && $status !== 'active') {
            throw new AuthorizationException("Shop is {$status} — no new operational transactions allowed");
        }
    }
}
