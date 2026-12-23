<?php

namespace App\Services\Admin;

use App\Models\GlobalRole;
use App\Models\Profile;
use App\Models\User;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Faithful port of the `manage-organization-user` edge function ("Step
 * A3 - Edit / suspend / reactivate a Head Office user"). Caller must be
 * super_admin. Cannot target self, cannot target a super_admin, target
 * must already hold one of Authz::ORG_ROLES.
 */
class OrganizationUserService
{
    /**
     * Port of the `create-organization-user` edge function: a Head Office
     * user with a temporary password they must change at first sign-in.
     *
     * @return array{0:int,1:array}
     */
    public function create(?string $callerId, array $u): array
    {
        if (! $callerId) {
            return [401, ['error' => 'Unauthorized']];
        }
        if (! Authz::isSuperAdmin($callerId)) {
            return [403, ['error' => 'Forbidden: super_admin required']];
        }
        $name = trim((string) ($u['full_name'] ?? ''));
        $email = strtolower(trim((string) ($u['email'] ?? '')));
        $phone = preg_replace('/\s+/', '', (string) ($u['phone'] ?? ''));
        $password = (string) ($u['password'] ?? '');
        $role = trim((string) ($u['role'] ?? ''));
        $status = ($u['status'] ?? '') === 'suspended' ? 'suspended' : 'active';

        $invalid = match (true) {
            $name === '' => ['Full name is required', 'user.full_name'],
            ! filter_var($email, FILTER_VALIDATE_EMAIL) => ['A valid email is required', 'user.email'],
            $phone === '' => ['Mobile number is required', 'user.phone'],
            strlen($password) < 8 => ['Temporary password must be at least 8 characters', 'user.password'],
            ! in_array($role, Authz::ORG_ROLES, true) => ['Invalid organization role', 'user.role'],
            default => null,
        };
        if ($invalid) {
            return [400, ['error' => $invalid[0], 'field' => $invalid[1]]];
        }
        if (User::where('email', $email)->exists() || Profile::where('email', $email)->exists()) {
            return [409, ['error' => 'A user with this email already exists', 'field' => 'user.email']];
        }
        if (Profile::where('phone', $phone)->exists()) {
            return [409, ['error' => 'A user with this mobile number already exists', 'field' => 'user.phone']];
        }

        $user = DB::transaction(function () use ($name, $email, $phone, $password, $role, $status) {
            $user = User::create(['name' => $name, 'email' => $email, 'password' => Hash::make($password)]);
            Profile::updateOrCreate(['user_id' => $user->id], [
                'full_name' => $name, 'email' => $email, 'phone' => $phone,
                'status' => $status, 'must_change_password' => true,
            ]);
            GlobalRole::create(['user_id' => $user->id, 'role' => $role]);

            return $user;
        });

        return [200, [
            'user' => ['user_id' => $user->id, 'email' => $email, 'full_name' => $name, 'role' => $role],
            'temp_password' => $password,
        ]];
    }

    /** @return array{0:int,1:array} [status, body] */
    public function manage(?string $callerId, string $action, string $targetId, array $patch): array
    {
        if (! $callerId) {
            return [401, ['error' => 'Unauthorized']];
        }
        if (! Authz::isSuperAdmin($callerId)) {
            return [403, ['error' => 'Forbidden: super_admin required']];
        }
        if ($targetId === '') {
            return [400, ['error' => 'user_id is required']];
        }
        if ($targetId === $callerId) {
            return [400, ['error' => 'Cannot modify your own account']];
        }

        $targetRoles = GlobalRole::where('user_id', $targetId)->pluck('role')->all();
        if (in_array('super_admin', $targetRoles, true)) {
            return [403, ['error' => 'Cannot modify a super_admin account']];
        }
        if (! array_intersect($targetRoles, Authz::ORG_ROLES)) {
            return [400, ['error' => 'Target is not an organization user']];
        }

        if (in_array($action, ['suspend', 'reactivate'], true)) {
            $status = $action === 'suspend' ? 'suspended' : 'active';
            Profile::where('user_id', $targetId)->update(['status' => $status, 'updated_at' => now()]);

            return [200, ['ok' => true, 'status' => $status]];
        }

        if ($action === 'update') {
            $update = ['updated_at' => now()];
            if (is_string($patch['full_name'] ?? null) && trim($patch['full_name']) !== '') {
                $update['full_name'] = trim($patch['full_name']);
            }
            if (array_key_exists('phone', $patch)) {
                $p = $patch['phone'];
                $normalized = $p === null ? null : (trim((string) $p) === '' ? null : preg_replace('/\s+/', '', (string) $p));
                $update['phone'] = $normalized;
            }
            if (count($update) > 1) {
                Profile::where('user_id', $targetId)->update($update);
            }

            if (is_string($patch['role'] ?? null) && $patch['role'] !== '') {
                if (! in_array($patch['role'], Authz::ORG_ROLES, true)) {
                    return [400, ['error' => 'Invalid organization role']];
                }
                GlobalRole::where('user_id', $targetId)->whereIn('role', Authz::ORG_ROLES)->delete();
                GlobalRole::create(['user_id' => $targetId, 'role' => $patch['role']]);
            }

            return [200, ['ok' => true]];
        }

        return [400, ['error' => 'Unknown action']];
    }
}
