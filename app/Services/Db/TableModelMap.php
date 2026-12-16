<?php

namespace App\Services\Db;

use Illuminate\Database\Eloquent\Model;

/**
 * Maps a raw table name (as used by the frontend's `.from('table_name')`
 * calls) to its Eloquent model class, by scanning app/Models/*.php for
 * `protected $table = "..."` once and caching the result. Using the real
 * Eloquent model (rather than a raw DB::table() query) for every generic
 * query means we automatically get ShopScope / BelongsToShop behaviour
 * (shop isolation + auto-fill on create) for free, exactly matching the
 * original Postgres RLS semantics - the whole reason Phase 2 built that
 * trait in the first place.
 */
class TableModelMap
{
    protected static ?array $map = null;

    public static function modelFor(string $table): ?string
    {
        return self::all()[$table] ?? null;
    }

    public static function newInstance(string $table): ?Model
    {
        $class = self::modelFor($table);
        return $class ? new $class : null;
    }

    protected static function all(): array
    {
        if (self::$map !== null) {
            return self::$map;
        }

        $map = [];
        foreach (glob(app_path('Models/*.php')) as $file) {
            $contents = file_get_contents($file);
            if (!preg_match('/protected \$table = "([a-z_0-9]+)"/', $contents, $m)) {
                continue;
            }
            if (!preg_match('/class (\w+)/', $contents, $cm)) {
                continue;
            }
            $map[$m[1]] = 'App\\Models\\'.$cm[1];
        }

        return self::$map = $map;
    }
}
