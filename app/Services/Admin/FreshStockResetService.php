<?php

namespace App\Services\Admin;

/**
 * Port of the `fresh-stock-reset` edge function.
 *
 * Same situation as CreateUserService / LegacyUserRolesCheck: this
 * function authorizes against the nonexistent `user_roles` table, so
 * it always returns 403 for everyone in current production -
 * FreshStockReset.tsx's reset button is already dead/unreachable
 * today. Preserved exactly rather than silently repointed at
 * global_roles, which would newly enable a destructive, irreversible,
 * financial-adjacent admin action (wiping sales/purchases/stock
 * history) that is not reachable in the app as it actually behaves
 * right now. If this gate is ever deliberately fixed, the original's
 * dry-run/execute logic (count every affected table; on execute,
 * delete sale/purchase/stock-movement/due/installment/supplier-payment
 * rows in dependency order, optionally reset account balances and
 * clear customers/suppliers, write an audit_logs row) is in
 * supabase/functions/fresh-stock-reset/index.ts and in this project's
 * session history - not reimplemented here dead/unreachable.
 */
class FreshStockResetService
{
    /** @return array{0:int,1:array} [status, body] */
    public function run(?string $callerId, array $body): array
    {
        if (! $callerId) {
            return [401, ['error' => 'Unauthorized']];
        }

        return [403, ['error' => 'Admin access required']];
    }
}
