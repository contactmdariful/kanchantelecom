<?php

namespace App\Services\Db;

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Eloquent\Builder;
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
            if (!TableAccess::known($table)) {
                throw new \RuntimeException("permission denied for table {$table}");
            }
            $this->assertIdentifiers($spec);

            if (in_array($action, ['insert', 'update', 'upsert'], true) && !empty($spec['payload'])) {
                $real = TableModelMap::newInstance($table)->getTable();
                $payload = (array) $spec['payload'];
                $spec['payload'] = array_is_list($payload)
                    ? array_map(fn ($row) => ColumnDefaults::blankToNull($real, (array) $row), $payload)
                    : ColumnDefaults::blankToNull($real, $payload);
            }

            // Installment plans follow their invoice's due (see InstallmentService).
            if ($action === 'select' && $table === 'installments' && auth()->id()) {
                app(\App\Services\Finance\InstallmentService::class)->sync(\App\Services\Authz::currentShopId(auth()->id()));
            }

            $handler = fn () => match ($action) {
                'select' => $this->doSelect($table, $spec),
                'insert' => $this->doInsert($table, $spec),
                'update' => $this->doUpdate($table, $spec),
                'upsert' => $this->doUpsert($table, $spec),
                'delete' => $this->doDelete($table, $spec),
                default => ['data' => null, 'error' => ['message' => "Unknown action: {$action}"], 'count' => null],
            };

            // One request = one atomic statement, as under PostgREST.
            return $action === 'select' ? $handler() : DB::transaction($handler);
        } catch (\Throwable $e) {
            return ['data' => null, 'error' => DbError::from($e), 'count' => null];
        }
    }

    protected function assertIdentifiers(array $spec): void
    {
        foreach ($spec['filters'] ?? [] as $f) {
            // `relation.column` filters target an embedded resource.
            foreach (explode('.', (string) ($f['col'] ?? ''), 2) as $part) {
                TableAccess::assertIdentifier($part);
            }
        }
        foreach ($spec['order'] ?? [] as $o) {
            TableAccess::assertIdentifier($o['col'] ?? null);
        }
        foreach (explode(',', (string) ($spec['or'] ?? '')) as $clause) {
            $parts = explode('.', $clause, 3);
            if (count($parts) === 3) {
                TableAccess::assertIdentifier($parts[0]);
            }
        }
        foreach ($spec['upsertOn'] ?? [] as $col) {
            TableAccess::assertIdentifier($col);
        }
        if (in_array($spec['action'], ['insert', 'update', 'upsert'], true)) {
            $payload = (array) ($spec['payload'] ?? []);
            foreach (array_is_list($payload) ? $payload : [$payload] as $row) {
                foreach (array_keys((array) $row) as $col) {
                    TableAccess::assertIdentifier($col);
                }
            }
        }
    }

    protected function baseQuery(string $table): Builder
    {
        if (!TableAccess::known($table)) {
            throw new \RuntimeException("permission denied for table {$table}");
        }

        return TableAccess::scopeRead($table, TableModelMap::newInstance($table)->newQuery());
    }

    /** Query for update/delete: visible rows narrowed to writable ones. */
    protected function writeQuery(string $table, array $spec): Builder
    {
        if (empty($spec['filters']) && empty($spec['or'])) {
            throw new \RuntimeException('UPDATE/DELETE requires a WHERE clause');
        }
        $query = TableAccess::scopeWrite($table, TableModelMap::newInstance($table)->newQuery());
        $this->applyFilters($query, $spec);

        return $query;
    }

    /** Tables whose model hooks must run on updates. */
    protected function needsModelEvents(string $table): bool
    {
        return in_array($table, ['accounts', 'transactions', 'categories', 'products', 'customers', 'suppliers'], true);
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

    /**
     * The frontend sends instants as ISO strings with a zone (e.g.
     * 2026-12-27T18:00:00.000Z = midnight in Dhaka). Stored timestamps are in
     * the app timezone and MySQL ignores the zone suffix, so convert first;
     * otherwise a day filter silently misses that day's evening.
     */
    protected function toAppTime(mixed $value): mixed
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/', $value)) {
            return $value;
        }

        return \Illuminate\Support\Carbon::parse($value)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    protected function applyFilters(Builder $query, array $spec): void
    {
        foreach ($spec['filters'] ?? [] as $f) {
            $col = $f['col'];
            if (str_contains($col, '.')) {
                // Embedded filters only make sense on reads; on a write they
                // must never silently widen the WHERE clause.
                if (($spec['action'] ?? null) !== 'select') {
                    throw new \RuntimeException('Invalid column name');
                }
                continue;
            }
            $op = $f['op'];
            $val = $this->toAppTime($f['value']);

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
    protected function applyOrDsl(Builder $query, string $dsl): void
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

    protected function applyOrder(Builder $query, array $spec): void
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
            // PostgREST embeds: `[alias:]relation[!fk_hint][!inner|left](columns)`,
            // e.g. `sales!inner(date)`, `sale:sale_id(id)` or
            // `exchange_item:stock_items!returns_exchange_stock_item_id_fkey(imei1)`.
            if (preg_match('/^(?:(\w+):)?(\w+)((?:!\w+)*)\s*\((.*)\)$/s', $part, $m)) {
                $modifiers = array_filter(explode('!', $m[3]));
                $hints = array_values(array_diff($modifiers, ['inner', 'left']));
                $embeds[$m[1] ?: $m[2]] = [
                    'relation' => $m[2],
                    'hint' => $hints[0] ?? null,
                    'inner' => in_array('inner', $modifiers, true),
                    'select' => $m[4],
                ];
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
        [$cols, $embeds] = $this->parseSelect($spec['select'] ?? null);
        $embeds = $this->applyEmbedFilters($table, $query, $spec, $embeds);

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

        // Always fetch real columns (not '*') when we need to resolve
        // embeds too, so we have the FK values to join on even if the
        // frontend's select string omitted them.
        if (!empty($embeds) && $cols === ['*']) {
            $query->select('*');
        } elseif ($cols !== ['*']) {
            // Keep the join keys, or embeds come back null when the caller
            // did not list the foreign key itself.
            $keys = [];
            foreach ($embeds as $name => $embed) {
                if ($rel = $this->relationFor($table, $name, $embed)) {
                    $keys[] = $rel['localKey'];
                }
            }
            $query->select(array_values(array_unique([...$cols, ...$keys])));
        }

        $this->applyOrder($query, $spec);

        // Pages must not overlap. Timestamps here have one-second precision,
        // so thousands of rows tie and MySQL may order ties differently for
        // each page, repeating some rows and dropping others.
        if (!empty($spec['order']) || isset($spec['limit']) || isset($spec['offset']) || isset($spec['range'])) {
            $key = $query->getModel()->getKeyName();
            // A few tables are keyed by (shop_id, ...) and have no id column.
            if (is_string($key) && $key !== ''
                && ($key !== 'id' || Schema::hasColumn($query->getModel()->getTable(), 'id'))) {
                $query->orderBy($query->getModel()->qualifyColumn($key));
            }
        }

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

    /**
     * PostgREST semantics for `.eq("sales.status", ...)`: the filter narrows
     * the embedded rows, and with `sales!inner(...)` it also narrows the
     * parents. Done in SQL so counts and limits stay correct.
     */
    protected function applyEmbedFilters(string $table, Builder $query, array $spec, array $embeds): array
    {
        foreach ($spec['filters'] ?? [] as $f) {
            if (!str_contains($f['col'], '.')) {
                continue;
            }
            [$name, $col] = explode('.', $f['col'], 2);
            if (!isset($embeds[$name])) {
                throw new \RuntimeException("'{$name}' is not an embedded resource in this request");
            }
            $embeds[$name]['filters'][] = ['col' => $col] + $f;
        }

        foreach ($embeds as $name => $embed) {
            if (!$embed['inner'] || empty($embed['filters']) || !($rel = $this->relationFor($table, $name, $embed))) {
                continue;
            }
            $related = $this->baseQuery($rel['relatedTable']);
            $this->applyFilters($related, ['action' => 'select', 'filters' => $embed['filters']]);
            $key = $rel['type'] === 'belongsTo' ? $rel['relatedKey'] : $rel['relatedKeyOnRelated'];
            $query->whereIn($rel['localKey'], $related->select($key));
        }

        return $embeds;
    }

    protected function relationFor(string $table, string $key, array $embed): ?array
    {
        $name = $embed['relation'] ?? $key;

        // `profiles:user_id(...)`: both sides point at the auth user.
        if ($key === 'profiles' && $name === 'user_id') {
            return ['type' => 'belongsTo', 'localKey' => 'user_id', 'relatedTable' => 'profiles', 'relatedKey' => 'user_id'];
        }

        return RelationResolver::resolve($table, $name, $embed['hint'] ?? null);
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
            $embedFilters = ['action' => 'select', 'filters' => $embedSpec['filters'] ?? []];

            $rel = $this->relationFor($table, $embedName, $embedSpec);
            if (!$rel) {
                foreach ($rows as $i => &$row) {
                    $row[$embedName] = null;
                    if ($isInner) {
                        $dropIndexes[$i] = true;
                    }
                }
                continue;
            }

            [$innerCols, $nested] = $this->parseSelect($innerSelect);
            $keep = $innerCols === ['*'] ? null : array_flip([...$innerCols, ...array_keys($nested)]);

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
                $relatedQuery = $this->baseQuery($rel['relatedTable'])->whereIn($rel['relatedKey'], $ids);
                $this->applyFilters($relatedQuery, $embedFilters);
                $related = $this->rowsToArray($relatedQuery->get());
                if ($nested) {
                    $related = $this->attachEmbeds($rel['relatedTable'], $related, $nested);
                }
                $relatedById = [];
                foreach ($related as $r) {
                    $relatedById[$r[$rel['relatedKey']]] = $keep === null ? $r : array_intersect_key($r, $keep);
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
                $relatedQuery = $this->baseQuery($rel['relatedTable'])->whereIn($rel['relatedKeyOnRelated'], $ids);
                $this->applyFilters($relatedQuery, $embedFilters);
                $related = $this->rowsToArray($relatedQuery->get());
                if ($nested) {
                    $related = $this->attachEmbeds($rel['relatedTable'], $related, $nested);
                }
                $byParent = [];
                foreach ($related as $r) {
                    $byParent[$r[$rel['relatedKeyOnRelated']]][] = $keep === null ? $r : array_intersect_key($r, $keep);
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

        if (!TableAccess::canWrite($table, 'insert')) {
            throw new \RuntimeException("new row violates row-level security policy for table \"{$table}\"");
        }

        $class = TableModelMap::modelFor($table);
        $inserted = [];

        foreach ($rowsIn as $attrs) {
            $instance = $class::create(TableAccess::guardPayload($table, $attrs, true));
            $inserted[] = $instance->getKey() ? ($instance->fresh()?->toArray() ?? $instance->toArray()) : $instance->toArray();
        }

        $returning = ($spec['select'] ?? null) !== null;
        $data = $returning ? ($isMany ? $inserted : ($inserted[0] ?? null)) : null;

        return ['data' => $data, 'error' => null, 'count' => null];
    }

    protected function doUpdate(string $table, array $spec): array
    {
        $returning = ($spec['select'] ?? null) !== null;
        $query = $this->writeQuery($table, $spec);
        // Same as RLS: a row the caller may not change is simply not matched.
        $allowed = TableAccess::canWrite($table, 'update');
        $payload = $allowed ? TableAccess::guardPayload($table, $spec['payload'], false) : [];
        $keys = [];

        if ($allowed && $payload !== []) {
            if ($this->needsModelEvents($table)) {
                foreach ($query->lockForUpdate()->get() as $row) {
                    $row->forceFill($payload)->save();
                    $keys[] = $row->getKey();
                }
            } else {
                // Bulk updates fire no model events, so check the shop here.
                if ($row = (clone $query)->first()) {
                    \App\Services\Shop\ShopWritableGuard::check($row);
                }
                if ($returning) {
                    $keyName = TableModelMap::newInstance($table)->getKeyName();
                    $keys = $keyName ? (clone $query)->pluck($keyName)->all() : [];
                }
                $columns = ColumnDefaults::columns(TableModelMap::newInstance($table)->getTable());
                foreach ($payload as $name => $value) {
                    $col = $columns[$name] ?? null;
                    if ($value === null && $col && !$col['nullable'] && ColumnDefaults::isText($col)) {
                        $payload[$name] = '';
                    }
                }
                $query->update($payload);
            }
        }

        if (!$returning) {
            return ['data' => null, 'error' => null, 'count' => null];
        }

        // Re-fetch by primary key: the update may have changed a filtered column.
        $rows = $keys === []
            ? []
            : $this->rowsToArray($this->baseQuery($table)->whereKey($keys)->get());

        if ($spec['single'] ?? false) {
            return count($rows) === 1
                ? ['data' => $rows[0], 'error' => null, 'count' => null]
                : ['data' => null, 'error' => ['message' => 'Expected exactly one row, got '.count($rows)], 'count' => null];
        }
        if ($spec['maybeSingle'] ?? false) {
            return ['data' => $rows[0] ?? null, 'error' => null, 'count' => null];
        }

        return ['data' => $rows, 'error' => null, 'count' => null];
    }

    protected function doUpsert(string $table, array $spec): array
    {
        $payload = $spec['payload'];
        $isMany = array_is_list($payload);
        $rowsIn = $isMany ? $payload : [$payload];
        $conflictCols = $spec['upsertOn'] ?? ['id'];

        $class = TableModelMap::modelFor($table);
        $result = [];
        $deny = "new row violates row-level security policy for table \"{$table}\"";

        foreach ($rowsIn as $attrs) {
            $keyAttrs = array_intersect_key($attrs, array_flip($conflictCols));
            $existing = null;
            // Without a complete conflict key this is a plain insert, never
            // "update whatever row happens to come first".
            if (count($keyAttrs) === count($conflictCols)) {
                $query = TableAccess::scopeWrite($table, (new $class)->newQuery());
                foreach ($keyAttrs as $col => $val) {
                    $val === null ? $query->whereNull($col) : $query->where($col, $val);
                }
                $existing = $query->first();
            }

            if (!TableAccess::canWrite($table, $existing ? 'update' : 'insert')) {
                throw new \RuntimeException($deny);
            }

            if ($existing) {
                $data = TableAccess::guardPayload($table, $attrs, false);
                if ($existing->getKeyName() && $existing->getKey()) {
                    $existing->forceFill($data)->save();
                    $instance = $existing->fresh();
                } else {
                    $query->update($data);
                    $instance = $query->first();
                }
            } else {
                $instance = $class::create(TableAccess::guardPayload($table, $attrs, true));
                $instance = $instance->getKey() ? ($instance->fresh() ?? $instance) : $instance;
            }
            $result[] = $instance?->toArray() ?? $attrs;
        }

        return ['data' => $isMany ? $result : ($result[0] ?? null), 'error' => null, 'count' => null];
    }

    protected function doDelete(string $table, array $spec): array
    {
        $returning = ($spec['select'] ?? null) !== null;
        $query = $this->writeQuery($table, $spec);

        if (!TableAccess::canWrite($table, 'delete')) {
            return ['data' => $returning ? [] : null, 'error' => null, 'count' => null];
        }

        $before = $returning ? (clone $query)->get() : null;

        if ($this->needsModelEvents($table)) {
            foreach ($query->lockForUpdate()->get() as $row) {
                $row->delete();
            }
        } else {
            $query->delete();
        }

        $data = $returning ? $this->rowsToArray($before) : null;

        return ['data' => $data, 'error' => null, 'count' => null];
    }
}
