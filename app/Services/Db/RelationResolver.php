<?php

namespace App\Services\Db;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Resolves foreign-key relationships between tables by reading MySQL's own
 * information_schema (the actual, authoritative FK structure of the
 * database this app is really running queries against), without requiring
 * Eloquent relationship methods to be defined on every model. This backs
 * the "embedded select" feature of the generic query shim (e.g.
 * `.select('*, accounts(name)')` or `.select('id, stock_items(...)')`),
 * which PostgREST supported natively and which ~163 frontend files rely
 * on without any frontend code changes.
 *
 * NOTE: this used to read a pre-generated `.schema_raw/constraints.txt`
 * snapshot dumped from the original Postgres schema. That file is
 * (correctly) gitignored, which means it only ever existed in whichever
 * local sandbox generated it and was never actually shipped to
 * production - so on a real deploy `all()` silently returned an empty
 * list, every embedded-relation lookup silently resolved to nothing, and
 * every one of those ~163 frontend call sites would have silently gotten
 * back rows with no embedded relation data at all. Found via the same
 * root cause as a near-identical bug in `migrate:from-supabase`'s
 * date/json column detection. Querying MySQL's own information_schema
 * instead removes the fragile static-file dependency entirely and is
 * actually more correct: it reflects the real FK constraints of the
 * database being queried, not a frozen snapshot of the original Postgres
 * schema, and needs no live Supabase connection at request time (which
 * production's persistent .env doesn't carry anyway, by design).
 */
class RelationResolver
{
    protected static ?array $foreignKeys = null;

    /** Links the screens embed that have no database constraint behind them. */
    private const VIRTUAL = [
        ['table' => 'stock_items', 'column' => 'purchase_id', 'refTable' => 'purchases', 'refColumn' => 'id'],
        ['table' => 'transactions', 'column' => 'reference_id', 'refTable' => 'sales', 'refColumn' => 'id'],
    ];

    /**
     * @return array<int, array{table: string, column: string, refTable: string, refColumn: string}>
     */
    protected static function all(): array
    {
        if (self::$foreignKeys !== null) {
            return self::$foreignKeys;
        }

        return self::$foreignKeys = array_merge(Cache::rememberForever('db.foreign_keys', function () {
            $rows = DB::select(
                "select
                    kcu.TABLE_NAME as table_name,
                    kcu.COLUMN_NAME as column_name,
                    kcu.REFERENCED_TABLE_NAME as ref_table,
                    kcu.REFERENCED_COLUMN_NAME as ref_column
                 from information_schema.KEY_COLUMN_USAGE kcu
                 where kcu.TABLE_SCHEMA = DATABASE()
                   and kcu.REFERENCED_TABLE_NAME is not null"
            );

            $fks = [];
            foreach ($rows as $r) {
                $fks[] = [
                    'table' => $r->table_name,
                    'column' => $r->column_name,
                    'refTable' => $r->ref_table,
                    'refColumn' => $r->ref_column,
                ];
            }

            return $fks;
        }), self::VIRTUAL);
    }

    /**
     * Find how `$baseTable` relates to `$embedName` (which is either a real
     * table name, as PostgREST embeds are usually written, or a FK column
     * name with "_id" stripped - we try both).
     *
     * Returns a resolution descriptor the QueryExecutor can use to fetch
     * the related rows, or null if no relationship could be determined.
     */
    public static function resolve(string $baseTable, string $embedName, ?string $hint = null): ?array
    {
        $fks = self::all();

        // An explicit column (`sale_id`) or constraint hint
        // (`returns_exchange_stock_item_id_fkey`) picks that exact key.
        $column = $hint
            ? preg_replace(['/^'.preg_quote($baseTable, '/').'_/', '/_fkey$/'], '', $hint)
            : $embedName;
        foreach ($fks as $fk) {
            if ($fk['table'] === $baseTable && $fk['column'] === $column) {
                return [
                    'type' => 'belongsTo',
                    'localKey' => $fk['column'],
                    'relatedTable' => $fk['refTable'],
                    'relatedKey' => $fk['refColumn'],
                ];
            }
        }

        // Case 1: baseTable has a column referencing embedName (belongsTo).
        // e.g. sales.customer_id -> customers ; embed name "customers" or "customer".
        foreach ($fks as $fk) {
            if ($fk['table'] === $baseTable && (
                $fk['refTable'] === $embedName
                || $fk['refTable'] === self::singularize($embedName)
                || $fk['refTable'] === self::pluralize($embedName)
                || $fk['column'] === $embedName.'_id'
                || $fk['column'] === self::singularize($embedName).'_id'
            )) {
                return [
                    'type' => 'belongsTo',
                    'localKey' => $fk['column'],
                    'relatedTable' => $fk['refTable'],
                    'relatedKey' => $fk['refColumn'],
                ];
            }
        }

        // Case 2: embedName table has a column referencing baseTable (hasMany).
        // e.g. return_items.return_id -> returns ; from `returns`, embed "return_items".
        foreach ($fks as $fk) {
            if ($fk['refTable'] === $baseTable && (
                $fk['table'] === $embedName
                || $fk['table'] === self::singularize($embedName)
                || $fk['table'] === self::pluralize($embedName)
            )) {
                return [
                    'type' => 'hasMany',
                    'localKey' => $fk['refColumn'],
                    'relatedTable' => $fk['table'],
                    'relatedKeyOnRelated' => $fk['column'],
                ];
            }
        }

        return null;
    }

    protected static function singularize(string $s): string
    {
        return preg_replace('/s$/', '', $s);
    }

    protected static function pluralize(string $s): string
    {
        return str_ends_with($s, 's') ? $s : $s.'s';
    }
}
