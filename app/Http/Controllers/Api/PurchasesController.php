<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Purchasing\CancelPurchaseService;
use App\Services\Purchasing\EditPurchaseService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

/**
 * Replaces the Supabase RPC calls the frontend used to make directly
 * (supabase.rpc('cancel_purchase', {...}), etc). One endpoint per RPC,
 * kept 1:1 so the frontend rewiring in Phase 6 is a small, mechanical
 * change.
 */
class PurchasesController extends Controller
{
    public function cancel(Request $request, string $purchase, CancelPurchaseService $service)
    {
        try {
            $result = $service->run($request->user()?->id, $purchase);

            return response()->json($result);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function edit(Request $request, string $purchase, EditPurchaseService $service)
    {
        try {
            $result = $service->run(
                $request->user()?->id,
                $purchase,
                $request->input('invoice_no'),
                $request->input('date'),
                $request->has('paid_amount') ? (float) $request->input('paid_amount') : null,
                $request->input('notes'),
                $request->input('memo_url'),
                $request->input('supplier_id'),
            );

            return response()->json($result);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
