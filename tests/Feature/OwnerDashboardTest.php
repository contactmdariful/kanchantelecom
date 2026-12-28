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
        // Only the shop that traded first prints the shared business settings.
        \Illuminate\Support\Facades\DB::table('shops')->where('id', $b->id)->update(['created_at' => '2020-01-01']);
        \Illuminate\Support\Facades\DB::table('shops')->where('id', $a->id)->update(['created_at' => '2021-01-01']);
        $this->assertTrue($this->postJson('/api/db/rpc/uses_business_settings', ['args' => ['_shop_id' => $b->id]])->json('data'));
        \Illuminate\Support\Facades\DB::table('sales')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'shop_id' => $a->id, 'invoice_no' => 'X-1', 'date' => now('Asia/Dhaka')->toDateString(), 'status' => 'cancelled', 'created_at' => now()]);
        $this->assertTrue($this->postJson('/api/db/rpc/uses_business_settings', ['args' => ['_shop_id' => $a->id]])->json('data'));
        $this->assertFalse($this->postJson('/api/db/rpc/uses_business_settings', ['args' => ['_shop_id' => $b->id]])->json('data'));

        // A second shop's admin cannot change the first shop's printed details.
        \Illuminate\Support\Facades\DB::table('store_settings')->delete();
        $row = \App\Models\StoreSetting::create(['store_name' => 'Alpha Store']);
        foreach ([[$b, 'Alpha Store'], [$a, 'New Name']] as [$shop, $expected]) {
            $admin = $make("admin-{$shop->code}@t.test");
            UserShopRole::create(['user_id' => $admin->id, 'shop_id' => $shop->id, 'role' => 'shop_admin', 'status' => 'active']);
            UserActiveShop::create(['user_id' => $admin->id, 'shop_id' => $shop->id]);
            Sanctum::actingAs($admin);
            $this->actingAs($admin);
            $this->postJson('/api/db/query', ['table' => 'store_settings', 'action' => 'update', 'payload' => ['store_name' => 'New Name'],
                'filters' => [['op' => 'eq', 'col' => 'id', 'value' => $row->id]]], ['X-Shop-Id' => $shop->id]);
            $this->assertSame($expected, $row->fresh()->store_name, $shop->name);
        }
        Sanctum::actingAs($owner);
        $this->actingAs($owner);
        $data = $this->postJson('/api/db/rpc/get_executive_dashboard', ['args' => ['p_range' => 'today']])->assertOk()->json('data');

        $shops = collect($data['shops'])->keyBy('name');
        $this->assertSame(['Alpha', 'Beta'], $shops->keys()->sort()->values()->all());
        $this->assertEquals(-75, $shops['Alpha']['net_profit'], json_encode($data['shops']));
        $this->assertEquals(0, $shops['Beta']['net_profit']);
        $this->assertContains('Alpha', array_column($data['team_today'], 'shop_name'));
        $this->assertNotEmpty($data['recent_activity']);
        $this->assertSame([], $data['alerts']);
    }
}
