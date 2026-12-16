<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Returns\ProcessReturnExchangeService;
use App\Services\Returns\VoidReturnExchangeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

/**
 * Replaces the Supabase RPC calls the frontend used to make directly
 * (supabase.rpc('process_return_exchange', {...}), etc).
 */
class ReturnsController extends Controller
{
    public function processReturnExchange(Request $request, ProcessReturnExchangeService $service)
    {
        try {
            $result = $service->run($request->user()?->id, $request->all());

            return response()->json($result, 201);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function voidReturnExchange(Request $request, string $returnId, VoidReturnExchangeService $service)
    {
        try {
            $result = $service->run($request->user()?->id, $returnId, (string) $request->input('reason', ''));

            return response()->json($result);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
