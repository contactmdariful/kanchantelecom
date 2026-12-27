<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Activity\ActivityRecorder;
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
    public function query(Request $request, QueryExecutor $executor, ActivityRecorder $activity)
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

        $before = $spec['action'] === 'select' ? [] : $activity->beforeQuery($spec);
        $result = $executor->run($spec);
        if ($spec['action'] !== 'select' && empty($result['error'])) {
            $activity->query($request->user()?->id, $spec, $result, $before);
        }

        return response()->json($result);
    }

    public function rpc(Request $request, RpcDispatcher $dispatcher, ActivityRecorder $activity, string $function)
    {
        $args = $request->input('args', []);
        $uid = $request->user()?->id;

        $before = $activity->beforeAction($function, (array) $args);
        $result = $dispatcher->dispatch($function, $args, $uid);
        if (empty($result['error'])) {
            $activity->action($uid, $function, (array) $args, $result['data'] ?? null, $before);
        }
        $status = $result['status'] ?? 200;
        unset($result['status']);

        return response()->json($result, $status);
    }
}
