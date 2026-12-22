<?php

namespace App\Services\Db;

use Illuminate\Support\Facades\DB;

/**
 * Several table writes that must all happen or none: transfers, supplier and
 * installment payments, reconciliation. Every write goes through
 * QueryExecutor, so it gets exactly the same permission checks as if the
 * browser had sent it on its own.
 *
 * A string "$ref:N.column" takes its value from the row written by step N.
 */
class AtomicBatchService
{
    public function __construct(private QueryExecutor $executor) {}

    public function run(?string $uid, array $ops): array
    {
        if (! $uid) {
            throw new \RuntimeException('not authenticated');
        }
        if ($ops === [] || count($ops) > 10) {
            throw new \RuntimeException('A batch needs between 1 and 10 steps');
        }

        return DB::transaction(function () use ($ops) {
            $rows = [];
            foreach (array_values($ops) as $i => $op) {
                if (! in_array($op['action'] ?? null, ['insert', 'update'], true)) {
                    throw new \RuntimeException('A batch only inserts or updates');
                }
                $payload = array_map(function ($value) use ($rows) {
                    if (is_string($value) && preg_match('/^\$ref:(\d+)\.(\w+)$/', $value, $m)) {
                        return $rows[(int) $m[1]][$m[2]] ?? throw new \RuntimeException('Unresolved batch reference');
                    }

                    return $value;
                }, (array) ($op['payload'] ?? []));

                $result = $this->executor->run([
                    'table' => (string) ($op['table'] ?? ''),
                    'action' => $op['action'],
                    'payload' => $payload,
                    'filters' => $op['filters'] ?? [],
                    'select' => '*',
                ]);
                if ($result['error']) {
                    throw new \RuntimeException($result['error']['message']);
                }
                $row = $result['data'][0] ?? $result['data'] ?? null;
                // An update that matches nothing means the record is gone or
                // not writable: undo the whole batch.
                if (! $row) {
                    throw new \RuntimeException("Could not save to {$op['table']}");
                }
                $rows[$i] = $row;
            }

            return $rows;
        });
    }
}
