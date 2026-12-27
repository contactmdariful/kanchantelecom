<?php

namespace App\Services\Db;

use App\Services\BdDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the empty / omitted value behaviour of the original Postgres database.
 *
 * - an empty text field is '' (never NULL) in a NOT NULL column;
 * - an omitted or null value in a NOT NULL column with a default gets the default;
 * - business dates that were `DEFAULT CURRENT_DATE` (lost in the MySQL port)
 *   are filled with today;
 * - user columns that were `DEFAULT auth.uid()` get the signed-in user.
 */
class ColumnDefaults
{
    /** table => date column that was DEFAULT CURRENT_DATE in Postgres. */
    private const TODAY = [
        'accounts' => 'opening_date', 'due_collections' => 'date', 'expenses' => 'date',
        'goods_receipts' => 'receive_date', 'installment_payments' => 'date', 'installments' => 'start_date',
        'mobile_banking_services' => 'date', 'opening_stock' => 'opening_date',
        'personal_ledger_transactions' => 'date', 'purchase_drafts' => 'date', 'purchase_orders' => 'order_date',
        'purchases' => 'date', 'reconciliations' => 'date', 'sales' => 'date',
        'supplier_payments' => 'date', 'transactions' => 'date', 'warranty_claims' => 'claim_date',
    ];

    /** table => column that was DEFAULT auth.uid() in Postgres. */
    private const CURRENT_USER = ['export_history' => 'user_id', 'audit_logs' => 'user_id'];

    private const TEXT_TYPES = ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext'];

    private static array $columns = [];

    /** Free text (uuid columns are CHAR(36) in MySQL and are not text). */
    public static function isText(array $col): bool
    {
        return in_array($col['type_name'], self::TEXT_TYPES, true) && $col['type'] !== 'char(36)';
    }

    public static function columns(string $table): array
    {
        return self::$columns[$table] ??= collect(Schema::getColumns($table))->keyBy('name')->all();
    }

    public static function apply(Model $model): void
    {
        $table = $model->getTable();
        $columns = self::columns($table);
        $attributes = $model->getAttributes();

        foreach ($attributes as $name => $value) {
            $col = $columns[$name] ?? null;
            if ($value !== null || !$col || $col['nullable'] || $name === $model->getKeyName()) {
                continue;
            }
            if (self::isText($col)) {
                $model->setAttribute($name, '');
            } elseif (!$model->exists && $col['default'] !== null) {
                unset($model[$name]); // let the database default apply
            }
        }

        $user = self::CURRENT_USER[$table] ?? null;
        if ($user && !$model->exists && blank($model->getAttributes()[$user] ?? null) && auth()->id()) {
            $model->setAttribute($user, auth()->id());
        }

        $date = self::TODAY[$table] ?? null;
        if ($date && !$model->exists && blank($model->getAttributes()[$date] ?? null)) {
            $model->setAttribute($date, BdDate::today());
        }
    }

    /** A blank form field sent for a number/date/uuid column means "no value". */
    public static function blankToNull(string $table, array $row): array
    {
        $columns = self::columns($table);
        foreach ($row as $name => $value) {
            $col = $columns[$name] ?? null;
            if ($value === '' && $col && !self::isText($col) && $col['type_name'] !== 'enum') {
                $row[$name] = null;
            }
            // The browser sends ISO-8601 (UTC) times; MariaDB wants shop-local "Y-m-d H:i:s".
            if ($col && in_array($col['type_name'], ['timestamp', 'datetime', 'date'], true)
                && is_string($value) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d(:\d\d(\.\d+)?)?(Z|[+-]\d\d:?\d\d)$/', $value)) {
                $local = \Carbon\Carbon::parse($value)->setTimezone(config('app.timezone'));
                $row[$name] = $local->format($col['type_name'] === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s');
            }
        }

        return $row;
    }
}
