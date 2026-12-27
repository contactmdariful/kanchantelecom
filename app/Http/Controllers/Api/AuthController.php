<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GlobalRole;
use App\Models\Profile;
use App\Models\User;
use App\Services\Authz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Replaces Supabase Auth (email/password sign-up+sign-in via GoTrue +
 * JWT) with Laravel's own users table + Sanctum personal access tokens,
 * for both the web (SPA) and the Android app.
 *
 * register() is the Laravel equivalent of the handle_new_user() Postgres
 * trigger: it creates the profiles row, and -- exactly like the original
 * trigger -- makes the very first user in the system a super_admin so
 * there's always at least one account that can administer the rest.
 */
class AuthController extends Controller
{
    public function register(Request $request)
    {
        // Public sign-up exists only to bootstrap the very first
        // (super_admin) account. Staff and shop admins are created by an
        // admin from inside the app; an open endpoint would let anyone on
        // the internet obtain a logged-in token.
        abort_if(User::query()->exists(), 403, 'Registration is closed. Ask your administrator for an account.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);

            Profile::create([
                'user_id' => $user->id,
                'full_name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'status' => 'active',
            ]);

            // Mirror handle_new_user(): if there is no global role at all
            // yet, this is the very first account -- make it super_admin.
            if (! GlobalRole::query()->exists()) {
                GlobalRole::create(['user_id' => $user->id, 'role' => 'super_admin']);
            }

            return $user;
        });

        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $profile = Profile::where('user_id', $user->id)->first();
        if ($profile && $profile->status !== 'active') {
            throw ValidationException::withMessages([
                'email' => ['This account is not active.'],
            ]);
        }

        if ($profile) {
            $profile->forceFill(['last_login_at' => now()])->save();
        }

        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out']);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'user' => $user,
            'profile' => Profile::where('user_id', $user->id)->first(),
            'is_super_admin' => Authz::isSuperAdmin($user->id),
            'current_shop_id' => Authz::currentShopId($user->id),
            'shops' => $user->shopRoles()->where('status', 'active')->with('shop')->get(),
        ]);
    }

    /**
     * Laravel equivalent of the set_active_shop(_shop uuid) RPC.
     */
    public function setActiveShop(Request $request)
    {
        $data = $request->validate([
            'shop_id' => ['required', 'uuid'],
        ]);

        try {
            $shop = Authz::setActiveShop($request->user()->id, $data['shop_id']);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['shop' => $shop]);
    }

    /**
     * Laravel equivalent of `supabase.auth.updateUser({ password })`:
     * the frontend's own change-password flow (ForcePasswordChange.tsx,
     * useProfile.ts) only ever sends a new password for the *currently
     * authenticated* session - no current-password re-entry - matching
     * GoTrue's updateUser() semantics (a valid session is itself the
     * authorization). This does NOT clear must_change_password; the
     * frontend calls the separate `mark_password_changed` RPC for that
     * immediately after, exactly as it does against Supabase today.
     */
    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:8'],
        ]);

        $request->user()->forceFill([
            'password' => Hash::make($data['password']),
        ])->save();

        return response()->json(['user' => $request->user()]);
    }

    /**
     * Mails a one-hour reset link. The answer is the same whether or not the
     * address has an account.
     */
    public function forgotPassword(Request $request)
    {
        $email = strtolower(trim($request->validate(['email' => ['required', 'email', 'max:255']])['email']));
        $mailer = app(\App\Services\Org\OrganizationMailer::class);
        if (! $mailer->ready()) {
            return response()->json(['configured' => false]);
        }

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        $status = $user ? (Profile::where('user_id', $user->id)->value('status') ?? 'active') : null;
        $recent = DB::table('password_reset_tokens')->where('email', $email)->where('created_at', '>', now()->subMinutes(2))->exists();

        if ($user && in_array($status, ['active', 'pending'], true) && ! $recent) {
            $token = \Illuminate\Support\Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(['email' => $email], ['token' => Hash::make($token), 'created_at' => now()]);
            $link = $mailer->siteUrl().'/reset-password?token='.$token.'&email='.urlencode($email);
            // After the response, so the wait does not show whether the account exists.
            \Illuminate\Support\defer(function () use ($mailer, $email, $link) {
                try {
                    $mailer->send($email, 'Reset your password',
                        "Open this link to choose a new password:\n\n{$link}\n\nIt works for one hour. If you did not ask for it, ignore this email.");
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }

        return response()->json(['configured' => true]);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:128'],
            'password' => ['required', 'string', 'min:8'],
        ]);
        $email = strtolower(trim($data['email']));
        $row = DB::table('password_reset_tokens')->where('email', $email)->first();
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $row || ! $user || now()->subHour()->greaterThan($row->created_at) || ! Hash::check($data['token'], $row->token)) {
            return response()->json(['message' => 'This link is no longer valid. Ask for a new one.'], 422);
        }

        DB::transaction(function () use ($user, $email, $data) {
            $user->forceFill(['password' => Hash::make($data['password'])])->save();
            Profile::where('user_id', $user->id)->update(['must_change_password' => false, 'password_changed_at' => now()]);
            // A new shop admin who sets their own password this way is active,
            // as after the first-login password change.
            app(\App\Services\Shop\ShopAdminActivationService::class)->activate($user->id);
            DB::table('password_reset_tokens')->where('email', $email)->delete();
            DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->delete();
        });
        app(\App\Services\Activity\ActivityRecorder::class)->event($user->id, '', 'auth', 'Reset password by email');

        return response()->json(['ok' => true]);
    }
}
