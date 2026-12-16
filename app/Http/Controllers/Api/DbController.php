<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Db\QueryExecutor;
use App\Services\Db\RpcDispatcher;
use Illuminate\Http\Request;

/**
 * The two generic endpoints backing the frontend's `supabase.from()` and
 * `supabase.rpc()` compatibility shim (see src/integrations/supabase/client.ts
 * in the React app, and docs/frontend-rewiring-notes.md for the full design).
 */
class DbController extends Controller
{
    public function query(Request $request, QueryExecutor $executor)
    {
        $spec = $request->validate([
            'table' => 'required|string',
            'action' => 'required|in:select,insert,update,upsert,delete',
            'select' => 'nullable|string',
            'filters' => 'nullable|array',
            'or' => 'nullable|string',
            'order' => 'nullable|array',
            'limit' => 'nullable|integer',
            'offset' => 'nullable|integer',
            'range' => 'nullable|array',
            'single' => 'nullable|boolean',
            'maybeSingle' => 'nullable|boolean',
            'count' => 'nullable|string',
            'head' => 'nullable|boolean',
            'payload' => 'nullable',
            'upsertOn' => 'nullable|array',
        ]);

        $result = $executor->run($spec);

        return response()->json($result);
    }

    public function rpc(Request $request, RpcDispatcher $dispatcher, string $function)
    {
        $args = $request->input('args', []);
        $uid = $request->user()?->id;

        $result = $dispatcher->dispatch($function, $args, $uid);
        $status = $result['status'] ?? 200;
        unset($result['status']);

        return response()->json($result, $status);
    }
}
