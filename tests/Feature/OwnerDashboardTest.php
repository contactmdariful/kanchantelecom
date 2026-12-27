<?php

namespace Tests\Feature;

use App\Models\{GlobalRole, Profile, Shop, User, UserActiveShop, UserShopRole};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OwnerDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_shop_shows_its_own_figures_and_staff(): void
    {
        $make = function (string $email) {
            $u = User::create(['name' => $email, 'email' => $email, 'password' => Hash::make('secret123')]);
            Profile::create(['user_id' => $u->id, 'full_name' => $email, 'email' => $email, 'status' => 'active']);

            return $u;
        };
        $a = Shop::create(['name' => 'Alpha', 'code' => 'A1', 'slug' => 'a1', 'status' => 'active']);
        $b = Shop::create(['name' => 'Beta', 'code' => 'B1', 'slug' => 'b1', 'status' => 'active']);
        $owner = $make('o@t.test');
        GlobalRole::create(['user_id' => $owner->id, 'role' => 'super_admin']);
        $staff = $make('s@t.test');
        UserShopRole::create(['user_id' => $staff->id, 'shop_id' => $a->id, 'role' => 'shop_admin', 'status' => 'active']);
        UserActiveShop::create(['user_id' => $staff->id, 'shop_id' => $a->id]);

        Sanctum::actingAs($staff);
        $this->actingAs($staff);
        $res = $this->postJson('/api/db/query', [
            'table' => 'expenses', 'action' => 'insert', 'payload' => ['date' => now('Asia/Dhaka')->toDateString(), 'amount' => 75, 'category' => 'Tea', 'shop_id' => $a->id,
                'account_id' => \App\Models\Account::create(['shop_id' => $a->id, 'name' => 'Cash', 'account_type' => 'cash', 'status' => 'active', 'opening_balance' => 500, 'current_balance' => 500])->id],
        ], ['X-Shop-Id' => $a->id]);
        $this->assertNull($res->json('error'), $res->getContent());
        $denied = $this->postJson('/api/db/rpc/get_executive_dashboard', ['args' => ['p_range' => 'today']]);
        $this->assertNotSame(200, $denied->status());

        Sanctum::actingAs($owner);
        $this->actingAs($owner);
        $data = $this->postJson('/api/db/rpc/get_executive_dashboard', ['args' => ['p_range' => 'today']])->assertOk()->json('data');

        $shops = collect($data['shops'])->keyBy('name');
        $this->assertSame(['Alpha', 'Beta'], $shops->keys()->sort()->values()->all());
        $this->assertEquals(-75, $shops['Alpha']['net_profit'], json_encode($data['shops']));
        $this->assertEquals(0, $shops['Beta']['net_profit']);
        $this->assertSame(['Alpha'], array_values(array_unique(array_column($data['team_today'], 'shop_name'))), json_encode($data['team_today']));
        $this->assertNotEmpty($data['recent_activity']);
        $this->assertSame([], $data['alerts']);
    }
}
