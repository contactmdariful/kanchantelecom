<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Faithful port of the Supabase Edge Function `verify-current-password`
 * (supabase/functions/verify-current-password/index.ts).
 *
 * The original identified the caller from their JWT, then used an
 * ISOLATED, throwaway Supabase client to attempt signInWithPassword against
 * the caller's own email + the supplied password - specifically so the
 * check never replaces/invalidates the caller's actual active session
 * (the way a normal sign-in call would). Our equivalent of "attempt a
 * sign-in in a side channel" is simply a direct Hash::check() against the
 * caller's own stored hash: Sanctum tokens aren't replaced by this check
 * either way, so there's no analogous "isolated client" plumbing needed -
 * the faithful behavior to preserve is the RESPONSE SHAPE and the fact
 * that a wrong password is a normal `{ok: false}` 200, not an error.
 */
class VerifyCurrentPasswordService
{
    /**
     * @return array{status: int, body: array}
     */
    public function verify(?string $callerId, string $password): array
    {
        if ($callerId === null) {
            return ['status' => 401, 'body' => ['error' => 'Unauthorized']];
        }

        if ($password === '' || strlen($password) > 200) {
            return ['status' => 400, 'body' => ['error' => 'Invalid password']];
        }

        $user = User::find($callerId);
        if (!$user) {
            return ['status' => 401, 'body' => ['error' => 'Unauthorized']];
        }

        if (!Hash::check($password, $user->password)) {
            return ['status' => 200, 'body' => ['ok' => false]];
        }

        return ['status' => 200, 'body' => ['ok' => true]];
    }
}
