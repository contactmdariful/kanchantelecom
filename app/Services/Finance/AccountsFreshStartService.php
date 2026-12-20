<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\AccountsResetSnapshot;
use App\Models\AuditLog;
use App\Models\Reconciliation;
use App\Models\Transaction;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of accounts_fresh_start(_new_openings jsonb). A
 * destructive, shop-wide "start over" operation: requires an active
 * shop and Authz::isAdminOrSuper(). _new_openings must be a JSON object
 * whose keys are a subset of this shop's own account ids (any other key
 * refuses the whole call with a count of the bad keys, before anything
 * is touched).
 *
 * Captures a full "before" snapshot (every account row in the shop, and
 * every transaction/reconciliation row about to be deleted) into
 * accounts_reset_snapshots BEFORE deleting anything - exactly like the
 * original's INSERT-then-DELETE ordering - so the operation is at least
 * auditable/recoverable-by-hand even though it has no in-app undo.
 *
 * Then, exactly like the original:
 *  1. Deletes every transaction in the shop whose reference_type is
 *     'manual' or 'reconciliation' (NOT every transaction - sale/
 *     purchase/expense-linked ledger entries are left alone).
 *  2. Deletes EVERY reconciliations row in the shop, with no
 *     reference_type filter at all (unlike the transactions delete).
 *  3. Applies the new opening_balance only to accounts present as a
 *     key in _new_openings - every other account's opening_balance is
 *     left untouched.
 *  4. Recomputes EVERY account's current_balance in the shop (not just
 *     the ones with a new opening) as opening_balance + the signed sum
 *     of its now-remaining transactions - run AFTER the deletes above,
 *     so it reflects the post-deletion ledger.
 *
 * Note: the "before" snapshot rows are captured via Eloquent's own
 * attribute/cast shape (decimals as strings, dates as Y-m-d, etc.)
 * rather than a byte-for-byte copy of the original Postgres row
 * format - this field is an audit/manual-recovery trail only, never
 * read back by any other business logic, so the shape difference is
 * an acceptable, disclosed divergence rather than a behavior change.
 */
class AccountsFreshStartService
{
    public function run(?string $uid, ?array $newOpenings): array
    {
        $shopId = Authz::assertActiveShop($uid);

        if (! $uid || ! Authz::isAdminOrSuper($uid)) {
            abort(403, 'Only Shop Admin or Super Admin can perform Accounts Fresh Start');
        }

        if ($newOpenings === null || ! $this->isAssocObject($newOpenings)) {
            abort(422, 'new_openings payload must be a JSON object');
        }

        $shopAccountIds = Account::withoutShopScope()->where('shop_id', $shopId)->pluck('id')->all();
        $badKeys = array_values(array_diff(array_keys($newOpenings), $shopAccountIds));
        if (count($badKeys) > 0) {
            abort(422, 'new_openings contains '.count($badKeys).' account id(s) not in this shop');
        }

        return DB::transaction(function () use ($uid, $shopId, $newOpenings) {
            $accountsBefore = Account::withoutShopScope()->where('shop_id', $shopId)->get()->map->toArray()->all();

            $txsToRemove = Transaction::withoutShopScope()
                ->where('shop_id', $shopId)
                ->whereIn('reference_type', ['manual', 'reconciliation'])
                ->get();
            $manualCount = $txsToRemove->count();
            $txsRemoved = $txsToRemove->map->toArray()->all();

            $recsToRemove = Reconciliation::withoutShopScope()->where('shop_id', $shopId)->get();
            $reconCount = $recsToRemove->count();
            $recsRemoved = $recsToRemove->map->toArray()->all();

            $snapshot = AccountsResetSnapshot::create([
                'shop_id' => $shopId,
                'performed_by' => $uid,
                'accounts_before' => $accountsBefore,
                'transactions_removed' => $txsRemoved,
                'reconciliations_removed' => $recsRemoved,
                'new_openings' => $newOpenings,
                'manual_count' => $manualCount,
                'recon_count' => $reconCount,
            ]);

            Transaction::withoutShopScope()
                ->where('shop_id', $shopId)
                ->whereIn('reference_type', ['manual', 'reconciliation'])
                ->delete();

            Reconciliation::withoutShopScope()->where('shop_id', $shopId)->delete();

            foreach ($newOpenings as $accountId => $newOpening) {
                Account::withoutShopScope()->where('id', $accountId)->where('shop_id', $shopId)
                    ->update(['opening_balance' => $newOpening]);
            }

            $accounts = Account::withoutShopScope()->where('shop_id', $shopId)->get(['id', 'opening_balance']);
            foreach ($accounts as $account) {
                $sum = Transaction::withoutShopScope()
                    ->where('account_id', $account->id)
                    ->selectRaw("COALESCE(SUM(CASE WHEN type = 'credit' THEN amount ELSE -amount END), 0) as net")
                    ->value('net');

                Account::withoutShopScope()->where('id', $account->id)
                    ->update(['current_balance' => (float) $account->opening_balance + (float) $sum]);
            }

            AuditLog::create([
                'shop_id' => $shopId,
                'user_id' => $uid,
                'entity_type' => 'accounts_fresh_start',
                'entity_id' => $snapshot->id,
                'action' => 'executed',
                'details' => [
                    'manual_count' => $manualCount,
                    'recon_count' => $reconCount,
                    'accounts_updated' => count($newOpenings),
                ],
            ]);

            return [
                'snapshot_id' => $snapshot->id,
                'manual_removed' => $manualCount,
                'reconciliations_removed' => $reconCount,
                'accounts_updated' => count($newOpenings),
            ];
        });
    }

    /**
     * jsonb_typeof(_new_openings) = 'object': a JSON-decoded PHP array
     * that is either empty, or has at least one non-sequential-integer
     * key (i.e. genuinely associative, not a list).
     */
    private function isAssocObject(array $value): bool
    {
        if ($value === []) {
            return true;
        }

        return array_keys($value) !== range(0, count($value) - 1);
    }
}
