<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Sales\CancelSaleService;
use App\Services\Sales\CompletePosSaleService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

/**
 * Replaces the Supabase RPC calls the frontend used to make directly
 * (supabase.rpc('complete_pos_sale', {...})). One endpoint per RPC, kept
 * 1:1 so the frontend rewiring in Phase 6 is a small, mechanical change.
 */
class SalesController extends Controller
{
    public function completePosSale(Request $request, CompletePosSaleService $service)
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

    public function cancelSale(Request $request, string $sale, CancelSaleService $service)
    {
        try {
            $result = $service->run($request->user()?->id, $sale);

            return response()->json($result);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
