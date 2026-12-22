<?php

namespace App\Services\Admin;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\GlobalRole;
use App\Models\InventoryLedger;
use App\Models\Product;
use App\Models\Profile;
use App\Models\Shop;
use App\Models\ShopStaffProfile;
use App\Models\StoreSetting;
use App\Models\Supplier;
use App\Models\UserShopRole;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of get_organization_overview() and
 * get_organization_shop_summary(p_limit, p_offset) - the two
 * super_admin/org-level dashboard RPCs.
 */
class OrganizationOverviewService
{
    private function authorize(?string $callerId): void
    {
        if (! $callerId) {
            abort(403, 'unauthorized');
        }
        $authorized = Authz::hasRole($callerId, 'super_admin')
            || Authz::hasRole($callerId, 'organization_manager')
            || GlobalRole::where('user_id', $callerId)->exists();
        if (! $authorized) {
            abort(403, 'forbidden');
        }
    }

    public function overview(?string $callerId): array
    {
        $this->authorize($callerId);

        $firstShop = Shop::orderBy('created_at', 'asc')->first();
        $storeSettings = StoreSetting::query()->first();

        $org = [
            'name' => $storeSettings?->store_name ?? $firstShop?->name ?? 'Organization',
            'code' => $firstShop?->code,
            'logo_url' => $storeSettings?->logo_url ?? $firstShop?->logo_url,
            'status' => $firstShop?->status ?? 'active',
            'created_at' => $firstShop?->created_at,
            'updated_at' => $this->latest($storeSettings?->updated_at, $firstShop?->updated_at),
            'timezone' => $firstShop?->timezone ?? 'Asia/Dhaka',
            'currency' => $firstShop?->currency ?? $storeSettings?->currency_symbol ?? 'BDT',
            'country' => $firstShop?->business_settings['country'] ?? 'Bangladesh',
            'business_type' => $firstShop?->business_settings['business_type'] ?? 'Retail',
            'email' => $storeSettings?->email ?? $firstShop?->email,
            'phone' => $storeSettings?->phone_1 ?? $firstShop?->phone,
            'address' => $storeSettings?->store_address ?? $firstShop?->address,
        ];

        $total = Shop::count();
        $active = Shop::where('status', 'active')->count();
        $suspended = Shop::where('status', 'suspended')->count();
        $archived = Shop::where('status', 'archived')->count();

        $withoutAdmin = Shop::whereNotExists(function ($q) {
            $q->selectRaw(1)
                ->from('user_shop_roles')
                ->whereColumn('user_shop_roles.shop_id', 'shops.id')
                ->where('user_shop_roles.role', 'shop_admin')
                ->where('user_shop_roles.status', 'active');
        })->count();

        $pendingSetup = Shop::where('status', 'active')
            ->whereNotExists(function ($q) {
                $q->selectRaw(1)->from('shop_staff_profiles')->whereColumn('shop_staff_profiles.shop_id', 'shops.id');
            })
            ->whereNotExists(function ($q) {
                $q->selectRaw(1)->from('products')->whereColumn('products.shop_id', 'shops.id');
            })
            ->count();

        $lowStockProducts = Product::where('track_stock', true)
            ->where('reorder_level', '>', 0)
            ->get(['id', 'reorder_level'])
            ->filter(function ($p) {
                $net = InventoryLedger::where('product_id', $p->id)->selectRaw('COALESCE(SUM(quantity_in - quantity_out),0) as net')->value('net');

                return (float) $net <= (float) $p->reorder_level;
            })
            ->count();

        $stats = [
            'total_shops' => $total,
            'active_shops' => $active,
            'suspended_shops' => $suspended,
            'archived_shops' => $archived,
            'total_org_users' => GlobalRole::count(),
            'active_users' => Profile::where('status', 'active')->count(),
            'shop_admins' => UserShopRole::where('role', 'shop_admin')->where('status', 'active')->distinct('user_id')->count('user_id'),
            'staff_members' => ShopStaffProfile::where('status', 'active')->count(),
            'products' => Product::count(),
            'customers' => Customer::whereNull('archived_at')->count(),
            'suppliers' => Supplier::whereNull('archived_at')->count(),
            'inventory_items' => InventoryLedger::distinct('product_id')->count('product_id'),
            'low_stock_products' => $lowStockProducts,
        ];

        $healthStatus = 'healthy';
        if ($withoutAdmin > 0 || $active === 0) {
            $healthStatus = 'critical';
        } elseif ($suspended > 0 || $pendingSetup > 0) {
            $healthStatus = 'warning';
        }

        $health = [
            'active_shops' => $active,
            'disabled_shops' => $suspended + $archived,
            'shops_without_admin' => $withoutAdmin,
            'shops_pending_setup' => $pendingSetup,
            'status' => $healthStatus,
        ];

        $managerRoles = ['accounts_manager', 'inventory_manager', 'auditor', 'support'];
        $usersSummary = [
            'super_admin' => GlobalRole::where('role', 'super_admin')->count(),
            'organization_admin' => GlobalRole::where('role', 'organization_manager')->count(),
            'managers' => GlobalRole::whereIn('role', $managerRoles)->count(),
            'shop_admins' => UserShopRole::where('role', 'shop_admin')->where('status', 'active')->distinct('user_id')->count('user_id'),
            'staff' => ShopStaffProfile::where('status', 'active')->count(),
        ];

        $activityRows = AuditLog::query()
            ->leftJoin('shops', 'shops.id', '=', 'audit_logs.shop_id')
            ->leftJoin('profiles', 'profiles.user_id', '=', 'audit_logs.user_id')
            ->where(function ($q) {
                $q->whereIn('audit_logs.entity_type', ['shop', 'user', 'role', 'shop_admin', 'organization_user', 'profile'])
                    ->orWhere('audit_logs.action', 'like', 'shop.%')
                    ->orWhere('audit_logs.action', 'like', 'user.%')
                    ->orWhere('audit_logs.action', 'like', 'role.%');
            })
            ->orderByDesc('audit_logs.created_at')
            ->limit(15)
            ->get([
                'audit_logs.id', 'audit_logs.action', 'audit_logs.entity_type', 'audit_logs.entity_id', 'audit_logs.created_at',
                'audit_logs.shop_id', 'shops.name as shop_name',
                'audit_logs.user_id', 'profiles.full_name as actor_name', 'profiles.email as actor_email',
                'audit_logs.details',
            ]);

        return [
            'org' => $org,
            'stats' => $stats,
            'health' => $health,
            'users_summary' => $usersSummary,
            'recent_activity' => $activityRows->map(fn ($r) => (array) $r->getAttributes())->all(),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function shopSummary(?string $callerId, int $limit = 10, int $offset = 0): array
    {
        $this->authorize($callerId);

        $limit = min(max($limit, 1), 100);
        $offset = max($offset, 0);

        $total = Shop::count();

        $shops = Shop::orderBy('created_at', 'asc')->orderBy('id')->limit($limit)->offset($offset)->get();

        $rows = [];
        foreach ($shops as $s) {
            $admin = UserShopRole::where('shop_id', $s->id)->where('role', 'shop_admin')->where('status', 'active')
                ->orderBy('created_at', 'asc')->first();
            $adminProfile = $admin ? Profile::where('user_id', $admin->user_id)->first() : null;

            $rows[] = [
                'id' => $s->id,
                'code' => $s->code,
                'name' => $s->name,
                'status' => $s->status,
                'created_at' => $s->created_at,
                'shop_admin' => $adminProfile?->full_name ?? $adminProfile?->email,
                'staff_count' => ShopStaffProfile::where('shop_id', $s->id)->where('status', 'active')->count(),
                'product_count' => Product::where('shop_id', $s->id)->count(),
                'customer_count' => Customer::where('shop_id', $s->id)->whereNull('archived_at')->count(),
                'inventory_count' => DB::table('stock_items')->where('shop_id', $s->id)->where('status', 'in_stock')->distinct('product_id')->count('product_id'),
            ];
        }

        return [
            'rows' => $rows,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    private function latest($a, $b)
    {
        if (! $a) {
            return $b;
        }
        if (! $b) {
            return $a;
        }

        return $a > $b ? $a : $b;
    }
}
