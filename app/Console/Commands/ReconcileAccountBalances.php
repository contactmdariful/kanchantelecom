<?php

namespace App\Console\Commands;

use App\Models\Account;
use Illuminate\Console\Command;

/**
 * Admin/maintenance utility. Faithful equivalent of the original Postgres
 * reconcile_all_account_balances() function: forces every account's
 * current_balance back to opening_balance + SUM(active transactions).
 *
 * In ordinary operation this should never be necessary -- every write to
 * `transactions` already recomputes the affected account's balance via
 * App\Models\Concerns\DerivesAccountBalance (see that file for the full
 * writeup of why this self-healing recompute, not an incremental delta,
 * is the system's real source of truth). This command exists purely as
 * a belt-and-braces admin tool, matching the original's own defense-in-
 * depth design, for the rare case of a direct data fix, an import, or
 * suspected drift that needs a forced re-derive.
 */
class ReconcileAccountBalances extends Command
{
    protected $signature = 'accounts:reconcile {--shop= : Only reconcile accounts for this shop_id}';

    protected $description = 'Recompute every account\'s current_balance from opening_balance + its active transactions ledger';

    public function handle(): int
    {
        $query = Account::withoutShopScope();

        if ($shopId = $this->option('shop')) {
            $query->where('shop_id', $shopId);
        }

        $changed = 0;
        $checked = 0;

        Account::withNegativeBalanceAllowed(function () use ($query, &$changed, &$checked) {
            $query->orderBy('id')->chunkById(100, function ($accounts) use (&$changed, &$checked) {
                foreach ($accounts as $account) {
                    $checked++;
                    $before = (float) $account->current_balance;
                    $account->touchBalance();
                    $after = (float) $account->fresh()->current_balance;
                    if (abs($after - $before) >= 0.005) {
                        $changed++;
                        $this->line(sprintf(
                            '  %s (%s): %.2f -> %.2f',
                            $account->name,
                            $account->id,
                            $before,
                            $after,
                        ));
                    }
                }
            });
        });

        $this->info("Checked {$checked} account(s), corrected {$changed}.");

        return self::SUCCESS;
    }
}
