<?php

namespace Tests\Feature;

use App\Models\{Expense, Shop, User, UserActiveShop, UserShopRole};
use App\Models\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportDateFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_utc_bounds_from_the_browser_are_compared_in_shop_time(): void
    {
        config(['app.timezone' => 'Asia/Dhaka']);
        $user = User::create(['name' => 'T', 'email' => 'r@t.test', 'password' => Hash::make('secret-pass')]);
        $shop = Shop::create(['code' => 'r', 'name' => 'R', 'status' => 'active']);
        UserShopRole::create(['user_id' => $user->id, 'shop_id' => $shop->id, 'role' => 'shop_admin', 'status' => 'active']);
        UserActiveShop::create(['user_id' => $user->id, 'shop_id' => $shop->id]);
        $expense = Expense::create(['shop_id' => $shop->id, 'category' => 'x', 'account_id' => Account::create(['shop_id' => $shop->id, 'name' => 'Cash', 'type' => 'cash', 'account_type' => 'cash', 'status' => 'active'])->id, 'amount' => 5, 'date' => '2026-03-10']);
        // Stored as shop-local time: 8 pm on the 10th.
        DB::table('expenses')->where('id', $expense->id)->update(['created_at' => '2026-03-10 20:00:00']);
        Sanctum::actingAs($user);

        // The 10th in Dhaka, as the browser sends it (UTC).
        $body = $this->postJson('/api/db/query', ['table' => 'expenses', 'action' => 'select', 'filters' => [
            ['op' => 'gte', 'col' => 'created_at', 'value' => '2026-03-09T18:00:00.000Z'],
            ['op' => 'lte', 'col' => 'created_at', 'value' => '2026-03-10T17:59:59.999Z'],
        ]])->json();

        $this->assertCount(1, $body['data'] ?? [], json_encode($body));
    }
}
