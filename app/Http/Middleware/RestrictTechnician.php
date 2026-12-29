<?php

namespace App\Http\Middleware;

use App\Services\Service\ServiceAccess;
use Closure;
use Illuminate\Http\Request;

/**
 * A technician login can use the servicing module and nothing else. Anything
 * not listed here is refused, including features added later.
 */
class RestrictTechnician
{
    private const PATHS = [
        'api/auth/*', 'api/data-version', 'api/storage/*/stream/*',
    ];

    /** Rows needed to draw the app: own account, own shops, shop name for the slip. */
    private const READ_TABLES = [
        'profiles', 'global_roles', 'user_shop_roles', 'user_permissions', 'user_active_shop',
        'shops', 'shop_settings', 'store_settings',
    ];

    private const FUNCTIONS = ['sign-in-with-identifier', 'verify-current-password'];

    public function handle(Request $request, Closure $next)
    {
        $uid = auth('sanctum')->id();

        if ($uid && ServiceAccess::technicianOnly($uid) && ! $this->allowed($request)) {
            $error = ['message' => 'A technician login can only use Servicing.', 'code' => '42501'];

            return $request->is('api/db/*')
                ? response()->json(['data' => null, 'error' => $error, 'count' => null], 200)
                : response()->json(['error' => $error], 403);
        }

        return $next($request);
    }

    private function allowed(Request $request): bool
    {
        if ($request->is(...self::PATHS)) {
            return true;
        }

        if ($request->is('api/functions/*')) {
            return in_array($request->segment(3), self::FUNCTIONS, true);
        }

        if ($request->is('api/db/rpc/*')) {
            $name = (string) $request->segment(4);

            return str_starts_with($name, 'service_') || in_array($name, ['set_active_shop', 'log_access_denial', 'get_shop_settings', 'uses_business_settings'], true);
        }

        if ($request->is('api/db/query')) {
            $table = (string) $request->input('table');
            if ($request->input('action') === 'select') {
                // Related rows asked for in the same query would bypass the list.
                return in_array($table, self::READ_TABLES, true) && $this->embedsAllowed((string) $request->input('select', '*'));
            }

            return $table === 'user_active_shop';
        }

        return false;
    }

    private function embedsAllowed(string $select): bool
    {
        preg_match_all('/([A-Za-z_][A-Za-z0-9_]*)\s*(?:![A-Za-z0-9_]+)?\s*\(/', $select, $m);

        return array_diff($m[1], self::READ_TABLES) === [];
    }
}
