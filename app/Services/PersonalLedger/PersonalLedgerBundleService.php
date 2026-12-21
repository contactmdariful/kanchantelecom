<?php

namespace App\Services\PersonalLedger;

use App\Models\PersonalLedgerPerson;
use App\Models\PersonalLedgerTransaction;
use App\Services\BdDate;

/**
 * Performance-only addition (not a port of any original Supabase RPC).
 *
 * The frontend's PersonalLedger.tsx fires usePersonalLedgerPeople() and
 * usePersonalLedgerSummary() together on mount. usePersonalLedgerSummary()
 * itself does a SECOND, separate read of personal_ledger_people (just
 * current_balance/status) purely to compute aggregates, plus a read of
 * today's active transactions - so one page load was already doing three
 * queries against two tables, one of them (personal_ledger_people) read
 * twice with different column selections. This bundles all of it into one
 * request: the full people list is read once and the summary aggregates
 * are computed from that same result, exactly reproducing
 * usePersonalLedgerSummary()'s original totalDeposited/totalHawlat/
 * activePersons logic (and a second, separate read for today's
 * transactions, which is genuinely different data).
 */
class PersonalLedgerBundleService
{
    public function bundle(): array
    {
        $people = PersonalLedgerPerson::orderBy('name')->get();

        $activePeople = $people->where('status', 'active');
        $totalDeposited = $activePeople->sum(fn ($p) => max(0, (float) $p->current_balance));
        $totalHawlat = $activePeople->sum(fn ($p) => max(0, -(float) $p->current_balance));

        $today = BdDate::today();
        $todayTx = PersonalLedgerTransaction::where('date', $today)
            ->where('status', 'active')
            ->get(['transaction_type', 'amount']);

        $todayCashIn = 0.0;
        $todayCashOut = 0.0;
        foreach ($todayTx as $tx) {
            if (in_array($tx->transaction_type, ['deposit', 'hawlat_received'], true)) {
                $todayCashIn += (float) $tx->amount;
            } elseif (in_array($tx->transaction_type, ['withdraw', 'expense', 'hawlat_given'], true)) {
                $todayCashOut += (float) $tx->amount;
            }
        }

        return [
            'people' => $people,
            'summary' => [
                'totalDeposited' => $totalDeposited,
                'totalHawlat' => $totalHawlat,
                'todayCashIn' => $todayCashIn,
                'todayCashOut' => $todayCashOut,
                'activePersons' => $activePeople->count(),
            ],
        ];
    }
}
