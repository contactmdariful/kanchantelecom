<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Finance\ChangeDueCollectionAccountService;
use App\Services\Finance\ChangeSalePaymentAccountService;
use App\Services\Finance\CollectCustomerBulkDueService;
use App\Services\Finance\CollectSaleDueService;
use App\Services\Finance\PostCashTransactionService;
use App\Services\Finance\PostExpenseService;
use App\Services\Finance\ReverseDueCollectionService;
use App\Services\Finance\UpdateExpenseService;
use App\Services\Finance\VoidCashTransactionService;
use App\Services\Finance\VoidExpenseService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

/**
 * Replaces the Supabase RPC calls the frontend used to make directly for
 * due-collection and manual cash-transaction management (collect_sale_due,
 * collect_customer_bulk_due, reverse_due_collection,
 * change_due_collection_account, post_cash_transaction,
 * void_cash_transaction). One endpoint per RPC, kept 1:1 so the frontend
 * rewiring in Phase 6 is a small, mechanical change.
 */
class FinanceController extends Controller
{
    public function collectSaleDue(Request $request, string $sale, CollectSaleDueService $service)
    {
        return $this->handle(fn () => $service->run(
            $request->user()?->id,
            $sale,
            (float) $request->input('amount'),
            (string) $request->input('account_id'),
            $request->input('note'),
        ));
    }

    public function collectCustomerBulkDue(Request $request, string $customer, CollectCustomerBulkDueService $service)
    {
        return $this->handle(fn () => $service->run(
            $request->user()?->id,
            $customer,
            (float) $request->input('amount'),
            (string) $request->input('account_id'),
            $request->input('note'),
        ));
    }

    public function reverseDueCollection(Request $request, string $collection, ReverseDueCollectionService $service)
    {
        return $this->handle(fn () => $service->run(
            $request->user()?->id,
            $collection,
            $request->input('reason'),
        ));
    }

    public function changeDueCollectionAccount(Request $request, string $collection, ChangeDueCollectionAccountService $service)
    {
        return $this->handle(fn () => $service->run(
            $request->user()?->id,
            $collection,
            (string) $request->input('new_account_id'),
            $request->input('reason'),
        ));
    }

    public function changeSalePaymentAccount(Request $request, string $transaction, ChangeSalePaymentAccountService $service)
    {
        return $this->handle(fn () => $service->run(
            $request->user()?->id,
            $transaction,
            (string) $request->input('new_account_id'),
            $request->input('reason'),
        ));
    }

    public function postCashTransaction(Request $request, PostCashTransactionService $service)
    {
        return $this->handle(fn () => $service->run($request->user()?->id, $request->all()));
    }

    public function voidCashTransaction(Request $request, string $transaction, VoidCashTransactionService $service)
    {
        return $this->handle(fn () => $service->run(
            $request->user()?->id,
            $transaction,
            (string) $request->input('reason', ''),
        ));
    }

    public function postExpense(Request $request, PostExpenseService $service)
    {
        return $this->handle(fn () => $service->run($request->user()?->id, $request->all()));
    }

    public function updateExpense(Request $request, string $expense, UpdateExpenseService $service)
    {
        return $this->handle(fn () => $service->run($request->user()?->id, $expense, $request->all()));
    }

    public function voidExpense(Request $request, string $expense, VoidExpenseService $service)
    {
        return $this->handle(fn () => $service->run($request->user()?->id, $expense, $request->input('reason')));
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
