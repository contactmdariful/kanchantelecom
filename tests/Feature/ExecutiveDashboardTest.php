<?php

namespace Tests\Feature;

use App\Models\{Customer, Due, GlobalRole, Product, Sale, Shop, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExecutiveDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_part_returned_sales_and_part_paid_dues_are_counted(): void
    {
        $admin = User::create(['name' => 'A', 'email' => 'x@t.test', 'password' => Hash::make('secret-pass')]);
        GlobalRole::create(['user_id' => $admin->id, 'role' => 'super_admin']);
        $shop = Shop::create(['code' => 's', 'name' => 'S', 'status' => 'active']);
        $product = Product::create(['shop_id' => $shop->id, 'name' => 'Cable', 'track_type' => 'quantity', 'status' => 'active']);

        // Sold 3 at 100 (cost 60), one came back: the sale total is already 200.
        $sale = Sale::create(['shop_id' => $shop->id, 'invoice_no' => 'INV-1', 'subtotal' => 200, 'total_amount' => 200, 'paid_amount' => 50, 'due_amount' => 150, 'payment_method' => 'due', 'status' => 'partially_returned', 'date' => today()->toDateString()]);
        $itemId = (string) Str::uuid();
        DB::table('sale_items')->insert(['id' => $itemId, 'shop_id' => $shop->id, 'sale_id' => $sale->id, 'product_id' => $product->id, 'quantity' => 3, 'unit_price' => 100, 'total' => 300, 'net_amount' => 300, 'unit_cost' => 60]);
        $returnId = (string) Str::uuid();
        DB::table('returns')->insert(['id' => $returnId, 'shop_id' => $shop->id, 'sale_id' => $sale->id, 'reason' => 'x', 'status' => 'completed']);
        DB::table('return_items')->insert(['id' => (string) Str::uuid(), 'return_id' => $returnId, 'product_id' => $product->id, 'sale_item_id' => $itemId, 'quantity' => 1, 'revenue_reversal' => 100, 'cogs_reversal' => 60]);
        $customer = Customer::create(['shop_id' => $shop->id, 'name' => 'C', 'phone' => '01700000000']);
        Due::create(['shop_id' => $shop->id, 'customer_id' => $customer->id, 'sale_id' => $sale->id, 'total_amount' => 200, 'paid_amount' => 50, 'remaining_amount' => 150, 'status' => 'partial']);

        Sanctum::actingAs($admin);
        $res = $this->postJson('/api/db/rpc/get_executive_dashboard', ['args' => ['_range' => 'today']]);
        $data = $res->json('data');

        $this->assertEquals(200, $data['totals']['range_sales'] ?? null, $res->getContent());
        $this->assertEquals(200, $data['totals']['today_sales']);
        $this->assertEquals(80, $data['totals']['gross_profit']);
        $this->assertEquals(150, $data['totals']['receivables']);
        $this->assertEquals(2, $data['top_products'][0]['qty']);
        $this->assertEquals(80, $data['top_shops'][0]['profit']);
    }
}
