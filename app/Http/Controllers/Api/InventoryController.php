<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Authz;
use App\Services\Inventory\InvAdjustStockService;
use App\Services\Inventory\InvSetOpeningStockService;
use App\Services\Inventory\MarkItemDamagedService;
use App\Services\Inventory\ScrapDamagedItemService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

/**
 * Replaces the Supabase RPC calls the frontend used to make directly for
 * inventory management (inv_adjust_stock, inv_set_opening_stock,
 * mark_item_damaged, scrap_damaged_item).
 */
class InventoryController extends Controller
{
    public function adjustStock(Request $request, InvAdjustStockService $service)
    {
        return $this->handle(fn () => $service->run(
            $request->user()?->id,
            Authz::assertActiveShop($request->user()?->id),
            $request->all(),
        ));
    }

    public function setOpeningStock(Request $request, InvSetOpeningStockService $service)
    {
        return $this->handle(fn () => $service->run(
            $request->user()?->id,
            Authz::assertActiveShop($request->user()?->id),
            $request->all(),
        ));
    }

    public function markItemDamaged(Request $request, MarkItemDamagedService $service)
    {
        return $this->handle(fn () => $service->run(
            $request->user()?->id,
            Authz::assertActiveShop($request->user()?->id),
            $request->all(),
        ));
    }

    public function scrapDamagedItem(Request $request, ScrapDamagedItemService $service)
    {
        return $this->handle(fn () => $service->run(
            $request->user()?->id,
            Authz::assertActiveShop($request->user()?->id),
            (string) $request->input('id'),
            (string) $request->input('stock_item_id'),
            $request->has('scrap_value') ? (float) $request->input('scrap_value') : null,
        ));
    }

    private function handle(\Closure $run)
    {
        try {
            return response()->json($run());
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
