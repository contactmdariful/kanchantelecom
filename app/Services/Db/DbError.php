<?php

namespace App\Services\Db;

use Illuminate\Database\QueryException;

/** Error payloads with the Postgres codes the screens already understand. */
class DbError
{
    public static function from(\Throwable $e): array
    {
        if ($e instanceof DuplicateValue) {
            return ['message' => $e->getMessage(), 'code' => '23505'];
        }
        if ($e instanceof QueryException) {
            report($e);

            return match ((int) ($e->errorInfo[1] ?? 0)) {
                1062 => ['message' => 'duplicate key value: '.($e->errorInfo[2] ?? ''), 'code' => '23505'],
                1451 => ['message' => 'This record is used elsewhere, so it cannot be deleted.', 'code' => '23503'],
                1452 => ['message' => 'A linked record was not found. Refresh the page and try again.', 'code' => '23503'],
                default => ['message' => $e->getMessage()],
            };
        }

        return ['message' => $e->getMessage()];
    }
}
