<?php

namespace App\Services\Db;

/**
 * Resolves foreign-key relationships between tables purely from the
 * cached schema dump (.schema_raw/constraints.txt), without requiring
 * Eloquent relationship methods to be defined on every model. This
 * backs the "embedded select" feature of the generic query shim
 * (e.g. `.select('*, accounts(name)')` or `.select('id, stock_items(...)')`),
 * which PostgREST supported natively and which ~163 frontend files rely
 * on without any frontend code changes.
 */
class RelationResolver
{
    protected static ?array $foreignKeys = null;

    /**
     * @return array<int, array{table: string, column: string, refTable: string, refColumn: string}>
     */
    protected static function all(): array
    {
        if (self::$foreignKeys !== null) {
            return self::$foreignKeys;
        }

        $path = base_path('.schema_raw/constraints.txt');
        $fks = [];

        if (is_file($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
                $parts = explode('|', $line);
                if (count($parts) < 5 || $parts[1] !== 'FOREIGN KEY') {
                    continue;
                }
                [$table, , , $column, $refs] = $parts;
                if (!str_starts_with($refs, 'refs:')) {
                    continue;
                }
                // refs:tablename(col)
                if (!preg_match('/^refs:([a-z_0-9]+)\(([a-z_0-9]+)\)$/', $refs, $m)) {
                    continue;
                }
                $fks[] = [
                    'table' => $table,
                    'column' => $column,
                    'refTable' => $m[1],
                    'refColumn' => $m[2],
                ];
            }
        }

        return self::$foreignKeys = $fks;
    }

    /**
     * Find how `$baseTable` relates to `$embedName` (which is either a real
     * table name, as PostgREST embeds are usually written, or a FK column
     * name with "_id" stripped - we try both).
     *
     * Returns a resolution descriptor the QueryExecutor can use to fetch
     * the related rows, or null if no relationship could be determined.
     */
    public static function resolve(string $baseTable, string $embedName): ?array
    {
        $fks = self::all();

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
