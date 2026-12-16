<?php

namespace App\Services\Admin;

/**
 * `create-user` and `fresh-stock-reset` are an older generation of edge
 * function (no phase-letter comment, unlike every other function in this
 * project) that authorize against a `user_roles` table. Confirmed via
 * `information_schema.tables` on the live Supabase project
 * (tdwmwnlylqujocbtkntv) that **no such table currently exists** - only
 * `global_roles` and `user_shop_roles` do, from a later roles refactor
 * these two functions were never updated for.
 *
 * In current production, that means `(callerRoles || [])` is always `[]`
 * for both functions (a `.from("user_roles")` select against a
 * nonexistent table returns no rows rather than throwing), so
 * `isAdmin`/`userRoles.includes(...)` is always false and BOTH functions
 * always return 403 Forbidden for literally everyone, including real
 * super admins - i.e. UserManagement.tsx's "create user" button and
 * FreshStockReset.tsx's reset button are already dead/unreachable in
 * production today.
 *
 * Preserving behavior exactly means preserving that - not quietly
 * "fixing" it to check global_roles instead, which would be new
 * behavior nobody asked for and a real functional change to a
 * financial-adjacent admin action (fresh-stock-reset deletes
 * transactional data). This class exists purely so both ports say WHY
 * they 403 everyone, in one place, instead of each silently duplicating
 * tribal knowledge.
 */
class LegacyUserRolesCheck
{
    public const ALWAYS_FORBIDDEN_REASON = 'Admin access required';
}
