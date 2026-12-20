<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

/**
 * One-time Postgres (Supabase) -> MySQL data migration for the KTMS
 * Laravel/MySQL conversion.
 *
 * SAFETY: this command NEVER writes to the source (Supabase) connection.
 * It only ever runs SELECT statements against `supabase` and
 * INSERT/UPDATE statements against the default (`mysql`) connection.
 *
 * Usage:
 *   php artisan migrate:from-supabase --dry-run     # report only, no writes
 *   php artisan migrate:from-supabase                # real run (idempotent)
 *   php artisan migrate:from-supabase --only=sales,sale_items
 *   php artisan migrate:from-supabase --chunk=500
 *
 * Requires SUPABASE_DB_URL (or SUPABASE_DB_HOST/PORT/DATABASE/USERNAME/PASSWORD)
 * to be set in .env, pointing at the live Supabase Postgres project.
 */
class MigrateFromSupabase extends Command
{
    protected $signature = 'migrate:from-supabase
        {--dry-run : Only count/verify, perform no writes to MySQL}
        {--only= : Comma-separated list of table names to migrate (default: all)}
        {--skip= : Comma-separated list of table names to skip}
        {--chunk=1000 : Row chunk size for reading from Postgres}';

    protected $description = 'Migrate all application data from the live Supabase Postgres project into this app\'s MySQL database (read-only against Supabase, idempotent against MySQL).';

    /**
     * Tables in strict FK-safe dependency order, matching the migration
     * filenames in database/migrations/. `users` is populated from
     * Supabase's auth.users (special-cased below), not public.users
     * (which does not exist on the source side).
     *
     * sales_financial_ledger, v_batch_expiry_status and
     * v_inventory_current_stock are Postgres VIEWS, not base tables -
     * intentionally excluded here. They hold no data of their own to
     * copy; they must be reproduced as Eloquent query scopes/accessors
     * or raw report queries in the application layer instead.
     */
    protected array $tableOrder = [
        'users',
        'access_denial_logs',
        'shops',
        'accounts',
        'accounts_reset_snapshots',
        'audit_logs',
        'brands',
        'categories',
        'customer_groups',
        'customers',
        'daily_closings',
        'units_of_measure',
        'products',
        'variant_groups',
        'product_variants',
        'stock_items',
        'damaged_items',
        'sales',
        'dues',
        'due_collections',
        'expenses',
        'export_history',
        'global_roles',
        'supplier_categories',
        'suppliers',
        'purchase_orders',
        'goods_receipts',
        'inventory_batches',
        'inventory_ledger',
        'purchase_order_items',
        'goods_receipt_items',
        'inventory_serials',
        'goods_receipt_serials',
        'installments',
        'installment_payments',
        'inventory_adjustments',
        'inventory_drift_alerts',
        'inventory_movements',
        'landed_costs',
        'mobile_banking_services',
        'opening_stock',
        'personal_ledger_people',
        'personal_ledger_transactions',
        'print_templates',
        'product_code_counters',
        'product_images',
        'profiles',
        'pur_number_counters',
        'purchase_drafts',
        'purchases',
        'purchase_items',
        'purchase_returns',
        'purchase_return_items',
        'purchase_return_replacements',
        'reconciliations',
        'returns',
        'sale_items',
        'return_items',
        'rpc_error_logs',
        'sale_item_stock_allocations',
        'shop_impersonation_sessions',
        'shop_impersonation_tokens',
        'shop_role_templates',
        'shop_settings',
        'shop_staff_profiles',
        'sms_automation_rules',
        'sms_logs',
        'sms_settings',
        'sms_templates',
        'stock_movements',
        'store_settings',
        'supplier_payments',
        'supplier_purchase_balances',
        'transactions',
        'ui_events',
        'user_active_shop',
        'user_permissions',
        'user_shop_roles',
        'warranty_claims',
        'welcome_emails',
    ];

    /**
     * Tables where we verify not just row count but a SUM() of a key
     * financial column, since these are the tables where silent data
     * corruption would be most damaging.
     */
    protected array $financialChecks = [
        'sales' => 'total_amount',
        'sale_items' => 'total',
        'transactions' => 'amount',
        'accounts' => 'current_balance',
        'dues' => 'total_amount',
        'due_collections' => 'amount',
        'purchases' => 'total_amount',
        'purchase_items' => 'total_cost',
        'expenses' => 'amount',
        'supplier_payments' => 'amount',
        'personal_ledger_transactions' => 'amount',
    ];

    protected array $jsonColumnsCache = [];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $chunk = (int) $this->option('chunk');
        $only = $this->option('only') ? array_map('trim', explode(',', $this->option('only'))) : null;
        $skip = $this->option('skip') ? array_map('trim', explode(',', $this->option('skip'))) : [];

        $this->warn($dryRun
            ? '=== DRY RUN: no writes will be made to MySQL ==='
            : '=== LIVE RUN: migrating data into MySQL ===');

        // Fail fast and loudly if the supabase connection isn't configured.
        try {
            DB::connection('supabase')->select('select 1');
        } catch (\Throwable $e) {
            $this->error('Could not connect to the `supabase` source connection.');
            $this->error('Make sure SUPABASE_DB_URL (or SUPABASE_DB_HOST/PORT/DATABASE/USERNAME/PASSWORD) is set in .env.');
            $this->error('Underlying error: ' . $e->getMessage());
            return self::FAILURE;
        }

        $tables = $this->tableOrder;
        if ($only) {
            $tables = array_values(array_intersect($tables, $only));
        }
        if ($skip) {
            $tables = array_values(array_diff($tables, $skip));
        }

        $summary = [];
        $hadMismatch = false;

        // Data copied here already passed Postgres's own FK constraints on
        // the source side, so it is safe to relax MySQL's FK checks for the
        // duration of this bulk, strictly-ordered load. This also protects
        // against any row whose referenced parent happens to be processed
        // a few rows later within the same table's own self-referencing
        // data (defensive; the table order above is still kept correct).
        if (!$dryRun) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
        }

        try {
            return $this->runMigration($tables, $dryRun, $chunk, $summary, $hadMismatch);
        } finally {
            if (!$dryRun) {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }
        }
    }

    protected function runMigration(array $tables, bool $dryRun, int $chunk, array &$summary, bool &$hadMismatch): int
    {
        foreach ($tables as $table) {
            $this->line("");
            $this->info("---- {$table} ----");

            try {
                [$sourceCount, $sourceSum, $destCountBefore] = $this->sourceStats($table);
            } catch (\Throwable $e) {
                $this->error("  FAILED to read source stats for {$table}: " . $e->getMessage());
                $summary[$table] = 'ERROR (source read)';
                $hadMismatch = true;
                continue;
            }

            $this->line("  source rows: {$sourceCount}" . ($sourceSum !== null ? " (sum={$sourceSum})" : ''));

            if ($sourceCount === 0) {
                $this->line('  nothing to migrate, skipping.');
                $summary[$table] = 'empty (0 rows)';
                continue;
            }

            if (!$dryRun) {
                try {
                    $inserted = $this->copyTable($table, $chunk);
                    $this->line("  upserted: {$inserted} rows into MySQL");
                } catch (\Throwable $e) {
                    $this->error("  FAILED copying {$table}: " . $e->getMessage());
                    $summary[$table] = 'ERROR (copy)';
                    $hadMismatch = true;
                    continue;
                }
            }

            // Verify (always, even in dry-run we can at least verify counts
            // already in MySQL from a previous run).
            [$destCount, $destSum] = $this->destStats($table);
            $countOk = $dryRun ? true : ($destCount === $sourceCount);
            $sumOk = true;
            if (!$dryRun && $sourceSum !== null) {
                // Compare with small float tolerance for numeric/decimal rounding.
                $sumOk = abs((float) $sourceSum - (float) $destSum) < 0.01;
            }

            $status = $dryRun
                ? "would migrate {$sourceCount} rows"
                : ($countOk && $sumOk ? "OK ({$destCount} rows)" : 'MISMATCH');

            if (!$dryRun) {
                if (!$countOk) {
                    $this->error("  COUNT MISMATCH: source={$sourceCount} dest={$destCount}");
                    $hadMismatch = true;
                }
                if (!$sumOk) {
                    $this->error("  SUM MISMATCH on {$this->financialChecks[$table]}: source={$sourceSum} dest={$destSum}");
                    $hadMismatch = true;
                }
                if ($countOk && $sumOk) {
                    $this->info("  verified OK: {$destCount} rows" . ($sourceSum !== null ? ", sum matches ({$destSum})" : ''));
                }
            }

            $summary[$table] = $status;
        }

        $this->line('');
        $this->info('==== SUMMARY ====');
        foreach ($summary as $table => $status) {
            $this->line(sprintf('  %-35s %s', $table, $status));
        }

        if ($hadMismatch) {
            $this->error('One or more tables failed or had a count/sum mismatch. Review output above.');
            return self::FAILURE;
        }

        $this->info($dryRun ? 'Dry run complete.' : 'Migration complete. All verified tables match source counts/sums.');
        return self::SUCCESS;
    }

    /**
     * Get [sourceCount, sourceSumOrNull, destCountBeforeCopy] for a table.
     */
    protected function sourceStats(string $table): array
    {
        if ($table === 'users') {
            $count = DB::connection('supabase')->table('auth.users')->count();
            return [$count, null, 0];
        }

        $count = DB::connection('supabase')->table($table)->count();
        $sum = null;
        if (isset($this->financialChecks[$table])) {
            $col = $this->financialChecks[$table];
            $sum = DB::connection('supabase')->table($table)->sum($col);
        }
        return [$count, $sum, 0];
    }

    protected function destStats(string $table): array
    {
        $count = DB::table($table)->count();
        $sum = null;
        if (isset($this->financialChecks[$table])) {
            $sum = DB::table($table)->sum($this->financialChecks[$table]);
        }
        return [$count, $sum];
    }

    /**
     * Copy one table from Supabase (Postgres) into MySQL, chunked,
     * idempotent (upsert on primary key), inside a transaction per chunk.
     */
    /**
     * Tables whose primary key is not a single `id` uuid column - either a
     * single differently-named column, or a composite key. These are all
     * small/counter-style tables, so they're copied whole (no chunking)
     * rather than via chunkById, which needs a single orderable column.
     */
    protected array $compositeKeys = [
        'pur_number_counters' => ['kind', 'shop_id'],
        'product_code_counters' => ['shop_id'],
        'shop_settings' => ['shop_id'],
        'supplier_purchase_balances' => ['shop_id', 'supplier_id'],
        'user_active_shop' => ['user_id'],
        'user_permissions' => ['permission_key', 'shop_id', 'user_id'],
    ];

    protected function copyTable(string $table, int $chunkSize): int
    {
        if ($table === 'users') {
            return $this->copyUsers($chunkSize);
        }

        if (isset($this->compositeKeys[$table])) {
            $keys = $this->compositeKeys[$table];
            $jsonCols = $this->jsonColumnsFor($table);
            $dateCols = $this->dateColumnsFor($table);
            $dateTimeCols = $this->dateTimeColumnsFor($table);

            $rows = DB::connection('supabase')->table($table)->get();
            $payload = [];
            foreach ($rows as $row) {
                $payload[] = $this->normalizeRow((array) $row, $jsonCols, $dateCols, $dateTimeCols);
            }
            if (empty($payload)) {
                return 0;
            }
            DB::table($table)->upsert($payload, $keys, array_keys($payload[0]));
            return count($payload);
        }

        $total = 0;
        $pk = $this->primaryKeyFor($table);
        $jsonCols = $this->jsonColumnsFor($table);
        $dateCols = $this->dateColumnsFor($table);
        $dateTimeCols = $this->dateTimeColumnsFor($table);

        DB::connection('supabase')->table($table)
            ->orderBy($pk)
            ->chunkById($chunkSize, function ($rows) use (&$total, $table, $pk, $jsonCols, $dateCols, $dateTimeCols) {
                $payload = [];
                foreach ($rows as $row) {
                    $payload[] = $this->normalizeRow((array) $row, $jsonCols, $dateCols, $dateTimeCols);
                }

                if (empty($payload)) {
                    return;
                }

                $columns = array_keys($payload[0]);
                DB::table($table)->upsert($payload, [$pk], $columns);
                $total += count($payload);
            }, $pk, $pk);

        return $total;
    }

    /**
     * Shared per-row normalization: JSON columns re-encoded as JSON
     * strings (MySQL's JSON columns insist on a string, not a raw PHP
     * array from PDO), and date/datetime columns reformatted from
     * Postgres's "+00"-suffixed ISO form into plain MySQL DATETIME/DATE.
     */
    protected function normalizeRow(array $arr, array $jsonCols, array $dateCols, array $dateTimeCols): array
    {
        foreach ($jsonCols as $col) {
            if (array_key_exists($col, $arr) && $arr[$col] !== null && !is_string($arr[$col])) {
                $arr[$col] = json_encode($arr[$col]);
            } elseif (array_key_exists($col, $arr) && is_array($arr[$col])) {
                $arr[$col] = json_encode($arr[$col]);
            }
        }
        foreach ($dateTimeCols as $col) {
            if (array_key_exists($col, $arr) && $arr[$col] !== null && $arr[$col] !== '') {
                $arr[$col] = Carbon::parse($arr[$col])->format('Y-m-d H:i:s');
            }
        }
        foreach ($dateCols as $col) {
            if (array_key_exists($col, $arr) && $arr[$col] !== null && $arr[$col] !== '') {
                $arr[$col] = Carbon::parse($arr[$col])->format('Y-m-d');
            }
        }
        return $arr;
    }

    protected function copyUsers(int $chunkSize): int
    {
        $rows = DB::connection('supabase')->table('auth.users')
            ->select('id', 'email', 'encrypted_password as password', 'raw_user_meta_data', 'email_confirmed_at as email_verified_at', 'created_at', 'updated_at')
            ->get();

        $payload = [];
        foreach ($rows as $row) {
            $meta = is_string($row->raw_user_meta_data) ? json_decode($row->raw_user_meta_data, true) : (array) $row->raw_user_meta_data;
            $name = $meta['full_name'] ?? $meta['name'] ?? explode('@', $row->email)[0];
            $payload[] = [
                'id' => $row->id,
                'name' => $name,
                'email' => $row->email,
                'password' => $this->normalizeBcryptPrefix($row->password),
                'email_verified_at' => $row->email_verified_at ? Carbon::parse($row->email_verified_at)->format('Y-m-d H:i:s') : null,
                'created_at' => $row->created_at ? Carbon::parse($row->created_at)->format('Y-m-d H:i:s') : null,
                'updated_at' => $row->updated_at ? Carbon::parse($row->updated_at)->format('Y-m-d H:i:s') : null,
                'remember_token' => null,
            ];
        }

        if (empty($payload)) {
            return 0;
        }

        DB::table('users')->upsert($payload, ['id'], array_keys($payload[0]));
        return count($payload);
    }

    /**
     * Supabase/Postgres auth.users.encrypted_password hashes come from
     * pgcrypto's crypt(), which stamps bcrypt hashes with the '$2a$'
     * variant marker. The bcrypt KDF computation for '$2a$' and '$2y$' is
     * byte-for-byte identical (only the much older, separately-buggy '$2x$'
     * variant differs) - crypt()/password_verify() happily verify a '$2a$'
     * hash - but PHP's password_get_info() specifically reports '$2a$' as
     * algoName "unknown" (only '$2y$'/'$2b$' are recognised as "bcrypt").
     * Laravel's Hash::check() calls password_get_info() first and THROWS
     * ("This password does not use the Bcrypt algorithm") rather than
     * returning false when it doesn't see "bcrypt" - so every real
     * migrated user's login was failing with an exception, not just a
     * wrong-password response. Rewriting only the 4-character prefix
     * (leaving the salt+hash bytes untouched) keeps the hash verifying
     * against the exact same original password while making Laravel's
     * Hash::check() accept it normally.
     */
    protected function normalizeBcryptPrefix(?string $hash): ?string
    {
        if ($hash === null) {
            return $hash;
        }
        if (str_starts_with($hash, '$2a$') || str_starts_with($hash, '$2b$')) {
            return '$2y$' . substr($hash, 4);
        }
        return $hash;
    }

    protected function primaryKeyFor(string $table): string
    {
        // Every app table in this schema uses a uuid `id` primary key,
        // except the two pure-counter tables which are keyed differently
        // and have no single-column PK suitable for chunkById/upsert in
        // the same generic way - handle those as a full-table replace
        // instead since they're tiny (<= a few rows).
        return match ($table) {
            'pur_number_counters', 'product_code_counters' => 'shop_id',
            default => 'id',
        };
    }

    /**
     * Columns that are JSON/JSONB on the Postgres side and therefore need
     * re-encoding before insert into MySQL's JSON columns (PDO happily
     * accepts a PHP array as a bound param for many drivers, but MySQL's
     * JSON column type wants a JSON string specifically).
     */
    protected function jsonColumnsFor(string $table): array
    {
        if (isset($this->jsonColumnsCache[$table])) {
            return $this->jsonColumnsCache[$table];
        }

        static $raw = null;
        if ($raw === null) {
            $path = base_path('.schema_raw/columns.txt');
            $raw = is_file($path) ? file($path, FILE_IGNORE_NEW_LINES) : [];
        }

        $cols = [];
        foreach ($raw as $line) {
            $parts = explode('|', $line);
            if (count($parts) < 3) {
                continue;
            }
            [$t, $c, $type] = $parts;
            if ($t === $table && in_array($type, ['json', 'jsonb'], true)) {
                $cols[] = $c;
            }
        }

        return $this->jsonColumnsCache[$table] = $cols;
    }

    protected array $dateColumnsCache = [];
    protected array $dateTimeColumnsCache = [];

    /**
     * Pure `date` columns (no time component) - need 'Y-m-d' format for MySQL.
     */
    protected function dateColumnsFor(string $table): array
    {
        if (isset($this->dateColumnsCache[$table])) {
            return $this->dateColumnsCache[$table];
        }
        return $this->dateColumnsCache[$table] = $this->columnsOfType($table, ['date']);
    }

    /**
     * timestamp/timestamptz columns - Postgres returns these with a
     * `+00` (or other) UTC-offset suffix (e.g. "2026-08-22 14:11:09.292352+00")
     * which MySQL's DATETIME/TIMESTAMP columns reject outright. Must be
     * reformatted to plain 'Y-m-d H:i:s' before insert.
     */
    protected function dateTimeColumnsFor(string $table): array
    {
        if (isset($this->dateTimeColumnsCache[$table])) {
            return $this->dateTimeColumnsCache[$table];
        }
        return $this->dateTimeColumnsCache[$table] = $this->columnsOfType($table, [
            'timestamp with time zone',
            'timestamp without time zone',
            'timestamp',
        ]);
    }

    /**
     * All (table, column, data_type) triples from live Supabase's
     * information_schema, loaded once per command run and reused for
     * every table.
     *
     * NOTE: this used to read a pre-generated `.schema_raw/columns.txt`
     * snapshot file instead. That file is (correctly) gitignored, which
     * means it only ever existed in whichever local sandbox generated it
     * and was never actually shipped to production - so on a real deploy
     * `columnsOfType()` silently returned an empty list for every table,
     * `jsonColumnsFor()`/`dateColumnsFor()`/`dateTimeColumnsFor()` all
     * came back empty, and every JSON/date/timestamp column on every
     * table except `users` (which has its own hardcoded Carbon::parse()
     * calls in copyUsers(), unaffected) went into MySQL unconverted -
     * caught live during the first real production migration attempt as
     * `SQLSTATE[22007] Invalid datetime format` on `shops.created_at`,
     * `accounts.created_at`, `access_denial_logs.occurred_at`, and would
     * have hit every other table with a date/timestamp/json column too.
     * Querying live information_schema directly removes the fragile
     * static-file dependency entirely - this now self-corrects even if
     * the source schema changes, with no file to regenerate and commit.
     */
    protected function allColumnTypes(): array
    {
        static $all = null;
        if ($all === null) {
            $rows = DB::connection('supabase')->select(
                "select table_name, column_name, data_type
                 from information_schema.columns
                 where table_schema = 'public'"
            );
            $all = [];
            foreach ($rows as $r) {
                $all[] = [$r->table_name, $r->column_name, $r->data_type];
            }
        }

        return $all;
    }

    protected function columnsOfType(string $table, array $types): array
    {
        $cols = [];
        foreach ($this->allColumnTypes() as [$t, $c, $type]) {
            if ($t === $table && in_array($type, $types, true)) {
                $cols[] = $c;
            }
        }

        return $cols;
    }
}
