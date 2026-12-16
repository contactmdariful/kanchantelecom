<?php

namespace App\Services\Admin;

/**
 * Port of the `create-user` edge function.
 *
 * See LegacyUserRolesCheck for why this always returns 403 in current
 * production: it authorizes against a `user_roles` table that has been
 * confirmed (via information_schema.tables on the live Supabase
 * project) not to exist in the live schema anymore - only global_roles
 * and user_shop_roles do. That means `isAdmin` is always false for
 * literally everyone today, including real super admins, so
 * UserManagement.tsx's "create user" flow is already dead/unreachable
 * in production. This port preserves that exactly rather than silently
 * "fixing" the gate to check global_roles, which would be new,
 * unrequested behavior for a user-provisioning admin action. If this
 * gate is ever deliberately pointed at global_roles, the original's
 * create logic (create auth user -> set profile.phone -> insert the
 * chosen role) is straightforward to restore from
 * supabase/functions/create-user/index.ts at that point - not
 * reimplemented here dead/unreachable, to avoid carrying code that can
 * never run.
 */
class CreateUserService
{
    /** @return array{0:int,1:array} [status, body] */
    public function create(?string $callerId, array $body): array
    {
        if (! $callerId) {
            return [401, ['error' => 'Unauthorized']];
        }

        return [403, ['error' => 'Forbidden: '.LegacyUserRolesCheck::ALWAYS_FORBIDDEN_REASON]];
    }
}
