<?php

namespace App\Services\Db;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Generic query engine backing the `/api/db/query` endpoint, which in turn
 * backs the frontend's PostgREST-style `supabase.from(table)...` calls via
 * the compatibility shim in the React app's `src/integrations/supabase/client.ts`.
 *
 * This exists so that ~163 frontend files using `.from()/.select()/.eq()/...`
 * chains need ZERO code changes for the Laravel/MySQL conversion - only the
 * one central client.ts file changes, satisfying the project's "nothing may
 * change" constraint far better than rewriting every call site individually.
 *
 * Uses the real Eloquent model for each table (via TableModelMap) wherever
 * one exists, so ShopScope / BelongsToShop (shop isolation + auto-fill on
 * create) apply automatically, exactly like the original Postgres RLS did.
 */
class QueryExecutor
{
    /**
     * @param  array  $spec  {
     *   table: string,
     *   action: 'select'|'insert'|'update'|'upsert'|'delete',
     *   select?: string,
     *   filters?: array<int, array{col:string, op:string, value:mixed}>,
     *   or?: string,              // raw PostgREST-style OR DSL string
     *   order?: array<int, array{col:string, ascending:bool, nullsFirst?:bool}>,
     *   limit?: int,
     *   offset?: int,
     *   single?: bool,
     *   maybeSingle?: bool,
     *   count?: 'exact',
     *   payload?: mixed,          // for insert/update/upsert
     *   upsertOn?: string[],      // conflict columns for upsert
     * }
     */
    public function run(array $spec): array
    {
        $table = $spec['table'];
        $action = $spec['action'];

        try {
            return match ($action) {
                'select' => $this->doSelect($table, $spec),
                'insert' => $this->doInsert($table, $spec),
                'update' => $this->doUpdate($table, $spec),
                'upsert' => $this->doUpsert($table, $spec),
                'delete' => $this->doDelete($table, $spec),
                default => ['data' => null, 'error' => ['message' => "Unknown action: {$action}"], 'count' => null],
            };
        } catch (\Throwable $e) {
            return ['data' => null, 'error' => ['message' => $e->getMessage()], 'count' => null];
        }
    }

    protected function baseQuery(string $table): Builder|QueryBuilder
    {
        $model = TableModelMap::newInstance($table);
        return $model ? $model->newQuery() : DB::table($table);
    }

    /**
     * Convert a single fetched row (an Eloquent Model when the table has a
     * mapped model, or a plain stdClass when falling back to DB::table())
     * into a plain associative array. NEVER use a raw `(array) $model` cast
     * - that exposes Eloquent's internal, null-byte-prefixed private/
     * protected properties (attributes, original, casts, ...) instead of
     * the row's actual columns.
     */
    protected function rowToArray($r): array
    {
        if ($r instanceof \Illuminate\Database\Eloquent\Model) {
            return $r->toArray();
        }
        return (array) $r;
    }

    /**
     * Convert a Collection (or single row / array of rows) of fetched
     * results into a plain array of associative arrays, via rowToArray().
     */
    protected function rowsToArray($rows): array
    {
        if ($rows instanceof \Illuminate\Support\Collection) {
            return $rows->map(fn ($r) => $this->rowToArray($r))->all();
        }
        if (is_array($rows)) {
            return array_map(fn ($r) => $this->rowToArray($r), $rows);
        }
        return $this->rowToArray($rows);
    }

    protected function applyFilters(Builder|QueryBuilder $query, array $spec): void
    {
        foreach ($spec['filters'] ?? [] as $f) {
            $col = $f['col'];
            $op = $f['op'];
            $val = $f['value'];

            match ($op) {
                'eq' => $query->where($col, '=', $val),
                'neq' => $query->where($col, '!=', $val),
                'gt' => $query->where($col, '>', $val),
                'gte' => $query->where($col, '>=', $val),
                'lt' => $query->where($col, '<', $val),
                'lte' => $query->where($col, '<=', $val),
                'like' => $query->where($col, 'like', str_replace('*', '%', $val)),
                'ilike' => $query->whereRaw('LOWER('.$col.') LIKE ?', [strtolower(str_replace('*', '%', $val))]),
                'in' => $query->whereIn($col, (array) $val),
                'is' => $val === null ? $query->whereNull($col) : $query->where($col, '=', $val),
                'not.is' => $val === null ? $query->whereNotNull($col) : $query->where($col, '!=', $val),
                'not.in' => $query->whereNotIn($col, (array) $val),
                'not' => $query->where($col, '!=', $val),
                'match' => null, // decomposed into individual eq filters by client.ts before this ever runs
                default => null,
            };
        }

        if (!empty($spec['or'])) {
            $this->applyOrDsl($query, $spec['or']);
        }
    }

    /**
     * Parse PostgREST's `.or("col.op.value,col.op.value")` DSL into a
     * single whereRaw-free OR group. Supports the operators actually used
     * in this codebase: eq, ilike, is (with not. prefix), neq.
     */
    protected function applyOrDsl(Builder|QueryBuilder $query, string $dsl): void
    {
        $clauses = explode(',', $dsl);
        $query->where(function ($q) use ($clauses) {
            foreach ($clauses as $clause) {
                // Format: column.op.value  OR  column.not.is.null
                $parts = explode('.', $clause, 3);
                if (count($parts) < 3) {
                    continue;
                }
                [$col, $op, $value] = $parts;

                if ($op === 'not' && str_starts_with($value, 'is.')) {
                    $v = substr($value, 3);
                    $q->orWhereNotNull($col);
                    continue;
                }

                $value = str_replace('*', '%', $value);
                $value = $value === 'null' ? null : $value;

                match ($op) {
                    'eq' => $q->orWhere($col, '=', $value),
                    'neq' => $q->orWhere($col, '!=', $value),
                    'ilike' => $q->orWhereRaw('LOWER('.$col.') LIKE ?', [strtolower($value)]),
                    'like' => $q->orWhere($col, 'like', $value),
                    'is' => $value === null ? $q->orWhereNull($col) : $q->orWhere($col, '=', $value),
                    default => null,
                };
            }
        });
    }

    protected function applyOrder(Builder|QueryBuilder $query, array $spec): void
    {
        foreach ($spec['order'] ?? [] as $o) {
            $query->orderBy($o['col'], ($o['ascending'] ?? true) ? 'asc' : 'desc');
        }
    }

    /**
     * Parse a PostgREST-style select string into [plainColumns, embeds].
     * e.g. "id, name, accounts(name, type)" -> (['id','name'], ['accounts' => 'name, type'])
     */
    protected function parseSelect(?string $select): array
    {
        if (!$select || trim($select) === '*') {
            return [['*'], []];
        }

        $cols = [];
        $embeds = [];

        // Split on top-level commas (not inside parens).
        $depth = 0;
        $buf = '';
        $parts = [];
        for ($i = 0; $i < strlen($select); $i++) {
            $ch = $select[$i];
            if ($ch === '(') {
                $depth++;
            }
            if ($ch === ')') {
                $depth--;
            }
            if ($ch === ',' && $depth === 0) {
                $parts[] = $buf;
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        if (trim($buf) !== '') {
            $parts[] = $buf;
        }

        foreach ($parts as $part) {
            $part = trim($part);
            // PostgREST embed syntax allows a join-type hint suffix on the
            // relation name, e.g. `sales!inner(date, status)` or
            // `accounts!left(name)`. Strip it before matching the plain
            // relation-name regex below, and remember whether it was
            // `!inner` so doSelect() can drop parent rows with no match
            // (inner-join semantics) instead of silently leaving them in
            // with a null embed, which is the default/`!left` behaviour.
            if (preg_match('/^([a-zA-Z_0-9]+)!(inner|left)\s*\((.*)\)$/s', $part, $m)) {
                $embeds[$m[1]] = ['select' => $m[3], 'inner' => $m[2] === 'inner'];
            } elseif (preg_match('/^([a-zA-Z_0-9]+)\s*\((.*)\)$/s', $part, $m)) {
                $embeds[$m[1]] = ['select' => $m[2], 'inner' => false];
            } elseif ($part !== '') {
                $cols[] = $part;
            }
        }

        if (empty($cols)) {
            $cols = ['*'];
        }

        return [$cols, $embeds];
    }

    protected function doSelect(string $table, array $spec): array
    {
        $query = $this->baseQuery($table);
        $this->applyFilters($query, $spec);

        $count = null;
        if (($spec['count'] ?? null) === 'exact') {
            $count = (clone $query)->count();
        }

        // `.select(cols, { count: 'exact', head: true })` -- supabase-js's
        // head mode: caller only wants the count, not any rows. Skip the
        // row fetch/embed-resolution entirely.
        if ($spec['head'] ?? false) {
            return ['data' => null, 'error' => null, 'count' => $count];
        }

        [$cols, $embeds] = $this->parseSelect($spec['select'] ?? null);

        // Always fetch real columns (not '*') when we need to resolve
        // embeds too, so we have the FK values to join on even if the
        // frontend's select string omitted them.
        if (!empty($embeds) && $cols === ['*']) {
            $query->select('*');
        } elseif ($cols !== ['*']) {
            $query->select($cols);
        }

        $this->applyOrder($query, $spec);

        if (isset($spec['limit'])) {
            $query->limit((int) $spec['limit']);
        }
        if (isset($spec['offset'])) {
            $query->offset((int) $spec['offset']);
        }
        if (isset($spec['range'])) {
            $query->offset((int) $spec['range'][0])->limit((int) $spec['range'][1] - (int) $spec['range'][0] + 1);
        }

        $rows = $this->rowsToArray($query->get());

        if (!empty($embeds)) {
            $rows = $this->attachEmbeds($table, $rows, $embeds);
        }

        if (($spec['single'] ?? false)) {
            if (count($rows) !== 1) {
                return ['data' => null, 'error' => ['message' => 'Expected exactly one row, got '.count($rows)], 'count' => $count];
            }
            return ['data' => $rows[0], 'error' => null, 'count' => $count];
        }

        if (($spec['maybeSingle'] ?? false)) {
            return ['data' => $rows[0] ?? null, 'error' => null, 'count' => $count];
        }

        return ['data' => $rows, 'error' => null, 'count' => $count];
    }

    protected function attachEmbeds(string $table, array $rows, array $embeds): array
    {
        // Tracks which row indexes (by spl_object-free integer position)
        // must be dropped afterwards because a `!inner` embed had no match
        // -- PostgREST's `relation!inner(...)` turns the embed into an
        // actual inner join, so a parent with zero matches is excluded
        // from the result entirely, not returned with a null/empty embed.
        $dropIndexes = [];

        foreach ($embeds as $embedName => $embedSpec) {
            $innerSelect = $embedSpec['select'];
            $isInner = $embedSpec['inner'];

            $rel = RelationResolver::resolve($table, $embedName);
            if (!$rel) {
                foreach ($rows as $i => &$row) {
                    $row[$embedName] = null;
                    if ($isInner) {
                        $dropIndexes[$i] = true;
                    }
                }
                continue;
            }

            [$innerCols,] = $this->parseSelect($innerSelect);

            if ($rel['type'] === 'belongsTo') {
                $ids = array_values(array_unique(array_filter(array_column($rows, $rel['localKey']))));
                if (empty($ids)) {
                    foreach ($rows as $i => &$row) {
                        $row[$embedName] = null;
                        if ($isInner) {
                            $dropIndexes[$i] = true;
                        }
                    }
                    continue;
                }
                $related = $this->baseQuery($rel['relatedTable'])
                    ->whereIn($rel['relatedKey'], $ids)
                    ->get();
                $relatedById = [];
                foreach ($related as $r) {
                    $r = $this->rowToArray($r);
                    $relatedById[$r[$rel['relatedKey']]] = $innerCols === ['*'] ? $r : array_intersect_key($r, array_flip($innerCols));
                }
                foreach ($rows as $i => &$row) {
                    $match = $relatedById[$row[$rel['localKey']] ?? null] ?? null;
                    $row[$embedName] = $match;
                    if ($isInner && $match === null) {
                        $dropIndexes[$i] = true;
                    }
                }
            } else { // hasMany
                $ids = array_values(array_unique(array_filter(array_column($rows, $rel['localKey']))));
                if (empty($ids)) {
                    foreach ($rows as $i => &$row) {
                        $row[$embedName] = [];
                        if ($isInner) {
                            $dropIndexes[$i] = true;
                        }
                    }
                    continue;
                }
                $related = $this->baseQuery($rel['relatedTable'])
                    ->whereIn($rel['relatedKeyOnRelated'], $ids)
                    ->get();
                $byParent = [];
                foreach ($related as $r) {
                    $r = $this->rowToArray($r);
                    $parentId = $r[$rel['relatedKeyOnRelated']];
                    $byParent[$parentId][] = $innerCols === ['*'] ? $r : array_intersect_key($r, array_flip($innerCols));
                }
                foreach ($rows as $i => &$row) {
                    $matches = $byParent[$row[$rel['localKey']] ?? null] ?? [];
                    $row[$embedName] = $matches;
                    if ($isInner && empty($matches)) {
                        $dropIndexes[$i] = true;
                    }
                }
            }
        }

        if (!empty($dropIndexes)) {
            $rows = array_values(array_diff_key($rows, $dropIndexes));
        }

        return $rows;
    }

    protected function doInsert(string $table, array $spec): array
    {
        $payload = $spec['payload'];
        $isMany = array_is_list($payload);
        $rowsIn = $isMany ? $payload : [$payload];

        $model = TableModelMap::newInstance($table);
        $inserted = [];

        foreach ($rowsIn as $attrs) {
            if ($model) {
                $instance = $model::create($attrs);
                $inserted[] = $instance->fresh()?->toArray() ?? $instance->toArray();
            } else {
                DB::table($table)->insert($attrs);
                $inserted[] = $attrs;
            }
        }

        $returning = ($spec['select'] ?? null) !== null;
        $data = $returning ? ($isMany ? $inserted : ($inserted[0] ?? null)) : null;

        return ['data' => $data, 'error' => null, 'count' => null];
    }

    protected function doUpdate(string $table, array $spec): array
    {
        $query = $this->baseQuery($table);
        $this->applyFilters($query, $spec);

        $matching = (clone $query)->get();
        $query->update($spec['payload']);

        $returning = ($spec['select'] ?? null) !== null;
        if (!$returning) {
            return ['data' => null, 'error' => null, 'count' => null];
        }

        // Re-fetch to return updated rows (matches supabase-js's .update().select() behaviour).
        $refetch = $this->baseQuery($table);
        $this->applyFilters($refetch, $spec);
        $rows = $this->rowsToArray($refetch->get());

        return ['data' => $rows, 'error' => null, 'count' => null];
    }

    protected function doUpsert(string $table, array $spec): array
    {
        $payload = $spec['payload'];
        $isMany = array_is_list($payload);
        $rowsIn = $isMany ? $payload : [$payload];
        $conflictCols = $spec['upsertOn'] ?? ['id'];

        $model = TableModelMap::newInstance($table);
        $result = [];

        foreach ($rowsIn as $attrs) {
            if ($model) {
                $keyAttrs = array_intersect_key($attrs, array_flip($conflictCols));
                $instance = $model::updateOrCreate($keyAttrs, $attrs);
                $result[] = $instance->fresh()?->toArray() ?? $instance->toArray();
            } else {
                DB::table($table)->upsert([$attrs], $conflictCols, array_keys($attrs));
                $result[] = $attrs;
            }
        }

        return ['data' => $isMany ? $result : ($result[0] ?? null), 'error' => null, 'count' => null];
    }

    protected function doDelete(string $table, array $spec): array
    {
        $query = $this->baseQuery($table);
        $this->applyFilters($query, $spec);

        $returning = ($spec['select'] ?? null) !== null;
        $before = $returning ? (clone $query)->get() : null;

        $query->delete();

        $data = $returning ? $this->rowsToArray($before) : null;

        return ['data' => $data, 'error' => null, 'count' => null];
    }
}
