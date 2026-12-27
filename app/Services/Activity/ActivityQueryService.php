<?php

namespace App\Services\Activity;

use App\Services\Authz;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reads the "who did what" history. A shop admin or manager sees their shop,
 * other staff their own actions, and the owner any shop or all of them.
 */
class ActivityQueryService
{
    public function list(?string $uid, array $in): array
    {
        if (! $uid) {
            abort(403, 'Not authenticated');
        }

        $shopId = $in['shop_id'] ?: null;
        $owner = Authz::isSuperAdmin($uid);
        $inside = Authz::requestedShop($uid);
        $query = DB::table('activity_logs as a');

        if ($inside !== null) {
            $shopId = $inside;
        } elseif (! $owner) {
            $shopId ??= Authz::currentShopId($uid);
            if (! $shopId || ! Authz::isShopMember($uid, $shopId)) {
                abort(403, 'Not authorized');
            }
        }

        if ($shopId) {
            $query->where('a.shop_id', $shopId);
        }
        if (! $owner && ! Authz::hasShopRole($uid, $shopId, ['shop_admin', 'manager'])) {
            $query->where('a.user_id', $uid);
        }

        // Everyone who appears in this scope, for the filter list.
        $userIds = (clone $query)->distinct()->pluck('a.user_id')->filter()->values()->all();

        if (! empty($in['user_id'])) {
            $query->where('a.user_id', $in['user_id']);
        }
        if (! empty($in['category'])) {
            $query->where('a.category', $in['category']);
        }
        if (! empty($in['from'])) {
            $query->where('a.created_at', '>=', substr((string) $in['from'], 0, 10).' 00:00:00');
        }
        if (! empty($in['to'])) {
            $query->where('a.created_at', '<=', substr((string) $in['to'], 0, 10).' 23:59:59');
        }
        if (($search = trim((string) ($in['search'] ?? ''))) !== '') {
            $query->where('a.summary', 'like', '%'.addcslashes($search, '%_\\').'%');
        }

        $total = (clone $query)->count();
        $rows = $query->orderByDesc('a.created_at')->orderByDesc('a.id')
            ->offset(max(0, (int) ($in['offset'] ?? 0)))
            ->limit(min(500, max(1, (int) ($in['limit'] ?? 50))))
            ->get();

        $names = $this->names(array_merge($userIds, $rows->pluck('user_id')->all()));
        $shops = DB::table('shops')->pluck('name', 'id');
        $tz = config('app.timezone');

        return [
            'total' => $total,
            'users' => collect($userIds)->map(fn ($id) => ['user_id' => $id, 'name' => $names[$id] ?? 'Removed user'])->sortBy('name')->values()->all(),
            'rows' => $rows->map(fn ($r) => [
                'id' => $r->id,
                'created_at' => Carbon::parse($r->created_at, $tz)->toIso8601String(),
                'user_id' => $r->user_id,
                'user_name' => $names[$r->user_id] ?? 'Removed user',
                'shop_id' => $r->shop_id,
                'shop_name' => $r->shop_id ? ($shops[$r->shop_id] ?? '') : '',
                'category' => $r->category,
                'summary' => $r->summary,
                'amount' => $r->amount === null ? null : (float) $r->amount,
            ])->all(),
        ];
    }

    /** Display names of the people who work in a shop (for "By" columns). */
    public function people(?string $uid, string $shopId): array
    {
        if (! $uid || (! Authz::isSuperAdmin($uid) && ! Authz::isShopMember($uid, $shopId))) {
            abort(403, 'Not authorized');
        }

        $ids = DB::table('user_shop_roles')->where('shop_id', $shopId)->pluck('user_id')
            ->merge(DB::table('global_roles')->pluck('user_id'))
            ->unique()->values()->all();

        return collect($this->names($ids))->map(fn ($name, $id) => ['user_id' => $id, 'name' => $name])->values()->all();
    }

    /** @return array<string,string> */
    private function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        $owners = DB::table('global_roles')->whereIn('user_id', $ids)->where('role', 'super_admin')->pluck('user_id')->flip();
        $profiles = DB::table('profiles')->whereIn('user_id', $ids)->get(['user_id', 'full_name', 'email'])->keyBy('user_id');
        $users = DB::table('users')->whereIn('id', $ids)->get(['id', 'name', 'email'])->keyBy('id');

        $out = [];
        foreach ($ids as $id) {
            $name = ($profiles[$id]->full_name ?? '') ?: ($users[$id]->name ?? '') ?: ($profiles[$id]->email ?? $users[$id]->email ?? '');
            if ($name === '') {
                continue;
            }
            $out[$id] = isset($owners[$id]) ? "$name (Owner)" : $name;
        }

        return $out;
    }
}
