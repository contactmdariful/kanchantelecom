<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Auth\PortalLoginService;
use Illuminate\Http\Request;

/**
 * Dispatches `supabase.functions.invoke(name, { body })` calls from the
 * frontend to their ported Laravel equivalents, by exact function name -
 * same pattern as RpcDispatcher for `supabase.rpc()`.
 *
 * The original app has 18 Supabase Edge Functions; this covers the ones
 * actually called from the frontend (see docs/frontend-rewiring-notes.md
 * for the full inventory and backlog). Calling an unmapped name returns a
 * clean 501 NOT_IMPLEMENTED rather than a silent failure.
 */
class EdgeFunctionController extends Controller
{
    public function invoke(Request $request, string $name)
    {
        $body = $request->input('body', $request->all());

        [$status, $responseBody] = match ($name) {
            'sign-in-with-identifier' => $this->signInWithIdentifier($body),
            default => [501, ['error' => ['code' => 'NOT_IMPLEMENTED', 'message' => "Edge function '{$name}' not yet ported"]]],
        };

        return response()->json($responseBody, $status);
    }

    protected function signInWithIdentifier(array $body): array
    {
        $method = (string) ($body['method'] ?? 'password');
        if ($method !== 'password') {
            return [400, ['error' => 'Login method not supported yet']];
        }

        $result = app(PortalLoginService::class)->attempt(
            (string) ($body['identifier'] ?? ''),
            (string) ($body['password'] ?? ''),
            (string) ($body['portal'] ?? ''),
        );

        return [$result['status'], $result['body']];
    }
}
