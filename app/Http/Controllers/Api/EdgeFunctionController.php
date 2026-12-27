<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Admin\CreateUserService;
use App\Services\Admin\FreshStockResetService;
use App\Services\Admin\OrganizationUserService;
use App\Services\Auth\PortalLoginService;
use App\Services\Auth\VerifyCurrentPasswordService;
use App\Services\Shop\ShopAdminActivationService;
use App\Services\Shop\ShopProvisioningService;
use App\Services\Shop\ShopSettingsUpdateService;
use App\Services\Shop\ShopStaffLifecycleService;
use App\Services\Shop\ShopStaffProvisioningService;
use App\Services\Sms\SendSmsService;
use Illuminate\Http\Request;

/**
 * Dispatches `supabase.functions.invoke(name, { body })` calls from the
 * frontend to their ported Laravel equivalents, by exact function name -
 * same pattern as RpcDispatcher for `supabase.rpc()`.
 *
 * The original app has 18 Supabase Edge Functions; this covers the 9
 * actually called from the frontend (see docs/frontend-rewiring-notes.md
 * for the full inventory and backlog). Calling an unmapped name returns a
 * clean 501 NOT_IMPLEMENTED rather than a silent failure.
 *
 * This route is deliberately public (outside auth:sanctum) since login
 * itself has to go through it - each handler below is responsible for
 * checking the caller's own identity/role, same as the Deno originals
 * did with `verify_jwt: false`. The caller id is resolved from the
 * Sanctum bearer token directly (not via route middleware), so an
 * invalid/missing token simply resolves to null and each handler's own
 * "unauthorized" check applies.
 */
class EdgeFunctionController extends Controller
{
    public function invoke(Request $request, string $name)
    {
        $body = $request->input('body', $request->all());
        $callerId = auth('sanctum')->id();

        [$status, $responseBody] = match ($name) {
            'sign-in-with-identifier' => $this->signInWithIdentifier($body),
            'verify-current-password' => (function () use ($callerId, $body) {
                $r = app(VerifyCurrentPasswordService::class)->verify($callerId, (string) ($body['password'] ?? ''));
                return [$r['status'], $r['body']];
            })(),
            'update-shop-settings' => app(ShopSettingsUpdateService::class)->attempt($callerId, $body),
            'send-sms' => app(SendSmsService::class)->send($callerId, $body),
            'sms-reminder-cron' => app(\App\Services\Sms\SmsReminderService::class)->run($callerId),
            'activate-shop-admin' => app(ShopAdminActivationService::class)->activate($callerId),
            'create-shop-staff' => app(ShopStaffProvisioningService::class)->create(
                $callerId,
                (string) ($body['shop_id'] ?? ''),
                (array) ($body['user'] ?? [])
            ),
            'create-shop-with-admin' => app(ShopProvisioningService::class)->create(
                $callerId,
                (array) ($body['shop'] ?? []),
                (array) ($body['admin'] ?? [])
            ),
            'manage-organization-user' => app(OrganizationUserService::class)->manage(
                $callerId,
                (string) ($body['action'] ?? ''),
                (string) ($body['user_id'] ?? ''),
                (array) ($body['patch'] ?? [])
            ),
            'manage-shop-staff' => app(ShopStaffLifecycleService::class)->manage(
                $callerId,
                (string) ($body['shop_id'] ?? ''),
                (string) ($body['user_id'] ?? ''),
                (string) ($body['action'] ?? ''),
                (array) ($body['payload'] ?? [])
            ),
            'create-user' => app(CreateUserService::class)->create($callerId, $body),
            'create-organization-user' => app(OrganizationUserService::class)->create($callerId, (array) ($body['user'] ?? [])),
            'manage-shop-lifecycle' => app(\App\Services\Shop\ShopLifecycleService::class)->manage($callerId, $body),
            'send-shop-invitation', 'cancel-shop-invitation', 'reset-shop-admin-password', 'manage-shop-admin-lifecycle'
                => app(\App\Services\Shop\ShopAdminManagementService::class)->handle($name, $callerId, $body),
            'fresh-stock-reset' => app(FreshStockResetService::class)->run($callerId, $body),
            default => [501, ['error' => ['code' => 'NOT_IMPLEMENTED', 'message' => "Edge function '{$name}' not yet ported"]]],
        };

        return response()->json($responseBody, $status);
    }

    protected function signInWithIdentifier(array $body): array
    {
        $method = (string) ($body['method'] ?? 'password');
        if ($method !== 'password') {
            return [400, ['error' => 'Login method not supported yet']];
        }

        $result = app(PortalLoginService::class)->attempt(
            (string) ($body['identifier'] ?? ''),
            (string) ($body['password'] ?? ''),
            (string) ($body['portal'] ?? ''),
        );

        return [$result['status'], $result['body']];
    }
}
