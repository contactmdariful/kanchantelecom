<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Authz;
use App\Services\PersonalLedger\CreatePersonalLedgerTransactionService;
use App\Services\PersonalLedger\EditPersonalLedgerTransactionService;
use App\Services\PersonalLedger\VoidPersonalLedgerTransactionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

/**
 * Replaces the Supabase RPC calls the frontend used to make directly for
 * the personal ledger ("Amanat/Hawlat") feature: create/edit/void a
 * personal ledger transaction.
 */
class PersonalLedgerController extends Controller
{
    public function create(Request $request, CreatePersonalLedgerTransactionService $service)
    {
        return $this->handle(fn () => $service->run(
            $request->user()?->id,
            Authz::assertActiveShop($request->user()?->id),
            $request->all(),
        ));
    }

    public function edit(Request $request, string $transaction, EditPersonalLedgerTransactionService $service)
    {
        return $this->handle(fn () => $service->run(
            $request->user()?->id,
            Authz::assertActiveShop($request->user()?->id),
            $transaction,
            $request->all(),
        ));
    }

    public function void(Request $request, string $transaction, VoidPersonalLedgerTransactionService $service)
    {
        return $this->handle(fn () => $service->run(
            $request->user()?->id,
            Authz::assertActiveShop($request->user()?->id),
            $transaction,
            (string) $request->input('reason', ''),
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
