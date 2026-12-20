<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\DailyClosing;
use App\Models\DueCollection;
use App\Models\Expense;
use App\Models\InstallmentPayment;
use App\Models\MobileBankingService;
use App\Models\Reconciliation;
use App\Models\SupplierPayment;
use App\Models\Transaction;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of the Postgres hard_delete_account(_account_id uuid) RPC.
 *
 * Requires an active shop context and Authz::isAdminOrSuper($uid) (matches
 * the original's is_shop_admin_or_super(), confirmed via pg_get_functiondef
 * to be logically identical to is_admin_or_super($uid)). Refuses to delete
 * an account that still has any transactions (the caller must delete or
 * reassign them first) - this is the original's only hard safety check;
 * it does NOT check expenses/due_collections/installment_payments/
 * supplier_payments/reconciliations/daily_closings/mobile_banking_services
 * row counts before deleting them, it just deletes them unconditionally.
 * That asymmetry (strict on transactions, silent cascade on everything
 * else) is reproduced exactly as in the original, not "fixed".
 *
 * All queries use withoutShopScope() since the account/related rows must
 * be looked up and deleted regardless of ShopScope's shop-id/super-admin
 * interplay - the explicit shop_id === v_shop check below is the actual
 * authorization, matching the original's own explicit comparison rather
 * than relying on Eloquent's global scope.
 */
class HardDeleteAccountService
{
    public function delete(?string $uid, string $accountId): array
    {
        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::isAdminOrSuper($uid)) {
            abort(403, 'Only Shop Admin or Super Admin can permanently delete accounts');
        }

        $account = Account::withoutShopScope()->find($accountId);
        if (! $account) {
            abort(404, 'Account not found');
        }

        if ($account->shop_id !== $shopId) {
            abort(403, 'Account belongs to a different shop');
        }

        $txCount = Transaction::withoutShopScope()->where('account_id', $accountId)->count();
        if ($txCount > 0) {
            abort(422, "Cannot delete account with {$txCount} existing transaction(s). Delete or reassign them first.");
        }

        $details = [
            'shop_id' => $shopId,
            'account_name' => $account->name,
            'account_type' => $account->account_type,
            'balance_at_delete' => $account->current_balance,
        ];

        DB::transaction(function () use ($accountId, $uid, $details) {
            Expense::withoutShopScope()->where('account_id', $accountId)->delete();
            DueCollection::withoutShopScope()->where('account_id', $accountId)->delete();
            InstallmentPayment::withoutShopScope()->where('account_id', $accountId)->delete();
            SupplierPayment::withoutShopScope()->where('account_id', $accountId)->delete();
            Reconciliation::withoutShopScope()->where('account_id', $accountId)->delete();
            DailyClosing::withoutShopScope()->where('account_id', $accountId)->delete();
            MobileBankingService::withoutShopScope()->where('account_id', $accountId)->delete();

            Account::withoutShopScope()->where('id', $accountId)->delete();

            AuditLog::create([
                'user_id' => $uid,
                'entity_type' => 'account',
                'entity_id' => $accountId,
                'action' => 'hard_delete',
                'details' => $details,
            ]);
        });

        return ['deleted' => true, 'account_id' => $accountId];
    }
}
