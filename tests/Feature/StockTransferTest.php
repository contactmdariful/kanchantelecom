<?php

namespace Tests\Feature;

use App\Models\{Account, Brand, Category, GlobalRole, Product, Shop, StockItem, User, UserActiveShop, UserShopRole};
use App\Services\Db\QueryExecutor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Stock moves between shops without either count drifting. */
class StockTransferTest extends TestCase
{
    use RefreshDatabase;

    private Shop $a;
    private Shop $b;
    private Shop $c;
    private User $adminA;
    private User $adminB;
    private User $adminC;
    private User $sellerA;
    private User $owner;
    private Product $charger;
    private Product $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Shop::create(['name' => 'Alpha', 'code' => 'A1', 'slug' => 'a1', 'status' => 'active']);
        $this->b = Shop::create(['name' => 'Beta', 'code' => 'B1', 'slug' => 'b1', 'status' => 'active']);
        $this->c = Shop::create(['name' => 'Gamma', 'code' => 'C1', 'slug' => 'c1', 'status' => 'active']);
        $this->adminA = $this->member('a@t.test', $this->a, 'shop_admin');
        $this->adminB = $this->member('b@t.test', $this->b, 'shop_admin');
        $this->adminC = $this->member('c@t.test', $this->c, 'shop_admin');
        $this->sellerA = $this->member('s@t.test', $this->a, 'sales_staff');
        $this->owner = User::create(['name' => 'o', 'email' => 'o@t.test', 'password' => Hash::make('secret123')]);
        GlobalRole::create(['user_id' => $this->owner->id, 'role' => 'super_admin']);

        $this->actingAs($this->adminA);
        $category = Category::create(['shop_id' => $this->a->id, 'name' => 'Accessories']);
        $brand = Brand::create(['shop_id' => $this->a->id, 'name' => 'Anker']);
        $this->charger = Product::create(['shop_id' => $this->a->id, 'name' => 'Charger', 'barcode' => 'CH-1', 'category_id' => $category->id,
            'brand_id' => $brand->id, 'track_type' => 'quantity', 'selling_price' => 500, 'cost_price' => 300]);
        $this->phone = Product::create(['shop_id' => $this->a->id, 'name' => 'Phone X', 'track_type' => 'imei', 'product_type' => 'mobile',
            'selling_price' => 15000, 'cost_price' => 12000]);
        foreach (range(1, 20) as $i) {
            StockItem::create(['shop_id' => $this->a->id, 'product_id' => $this->charger->id, 'barcode' => 'CH-1', 'cost_price' => 300, 'status' => 'in_stock']);
        }
        foreach (['111111111111111', '222222222222222'] as $imei) {
            StockItem::create(['shop_id' => $this->a->id, 'product_id' => $this->phone->id, 'imei1' => $imei, 'barcode' => $imei, 'cost_price' => 12000, 'status' => 'in_stock']);
        }
    }

    private function member(string $email, Shop $shop, string $role): User
    {
        $u = User::create(['name' => $email, 'email' => $email, 'password' => Hash::make('secret123')]);
        UserShopRole::create(['user_id' => $u->id, 'shop_id' => $shop->id, 'role' => $role, 'status' => 'active']);
        UserActiveShop::create(['user_id' => $u->id, 'shop_id' => $shop->id]);

        return $u;
    }

    private function rpc(User $user, ?Shop $inside, string $name, array $args): array
    {
        Sanctum::actingAs($user);
        $this->actingAs($user);

        return $this->postJson("/api/db/rpc/$name", ['args' => $args], $inside ? ['X-Shop-Id' => $inside->id] : [])->json();
    }

    private function stock(Shop $shop, string $product, string $status = 'in_stock'): int
    {
        return (int) DB::table('stock_items as s')->join('products as p', 'p.id', '=', 's.product_id')
            ->where('s.shop_id', $shop->id)->where('p.name', $product)->where('s.status', $status)->count();
    }

    private function send(array $items, ?User $user = null, ?Shop $to = null): array
    {
        return $this->rpc($user ?? $this->adminA, $this->a, 'send_stock_transfer',
            ['_payload' => ['from_shop' => $this->a->id, 'to_shop' => ($to ?? $this->b)->id, 'items' => $items]]);
    }

    private function unit(string $imei, Shop $shop): string
    {
        return (string) DB::table('stock_items')->where('shop_id', $shop->id)->where('imei1', $imei)->value('id');
    }

    public function test_stock_moves_only_when_received_and_reports_stay_balanced(): void
    {
        $sent = $this->send([['product_id' => $this->charger->id, 'quantity' => 10], ['stock_item_id' => $this->unit('111111111111111', $this->a)]]);
        $this->assertNull($sent['error'], json_encode($sent));
        $id = $sent['data']['id'];
        $this->assertSame(10, $this->stock($this->a, 'Charger'));
        $this->assertSame(1, $this->stock($this->a, 'Phone X'));
        $this->assertSame(0, $this->stock($this->b, 'Charger'));

        $detail = $this->rpc($this->adminB, $this->b, 'stock_transfer_detail', ['_transfer_id' => $id]);
        $this->assertSame(['New product', 'New product'], array_column($detail['data']['items'], 'receives_as'), json_encode($detail));
        $this->assertTrue($detail['data']['can_receive']);

        // The sender cannot receive it, nor can a third shop see it.
        $this->assertNotNull($this->rpc($this->adminA, $this->a, 'receive_stock_transfer', ['_transfer_id' => $id])['error']);
        $this->assertNotNull($this->rpc($this->adminC, $this->c, 'stock_transfer_detail', ['_transfer_id' => $id])['error']);
        $this->assertNotNull($this->rpc($this->adminC, $this->c, 'cancel_stock_transfer', ['_transfer_id' => $id])['error']);
        $this->assertSame([], $this->rpc($this->adminC, $this->c, 'list_stock_transfers', [])['data']);

        $got = $this->rpc($this->adminB, $this->b, 'receive_stock_transfer', ['_transfer_id' => $id]);
        $this->assertNull($got['error'], json_encode($got));
        $this->assertSame(10, $this->stock($this->b, 'Charger'));
        $this->assertSame(1, $this->stock($this->b, 'Phone X'));
        $this->assertSame(10, $this->stock($this->a, 'Charger'));

        $copy = DB::table('products')->where('shop_id', $this->b->id)->where('name', 'Charger')->first();
        $this->assertSame('CH-1', $copy->barcode);
        $this->assertSame('Accessories', DB::table('categories')->where('id', $copy->category_id)->where('shop_id', $this->b->id)->value('name'));
        $this->assertSame('Anker', DB::table('brands')->where('id', $copy->brand_id)->where('shop_id', $this->b->id)->value('name'));
        $this->assertSame(300.0, (float) DB::table('stock_items')->where('shop_id', $this->b->id)->where('product_id', $copy->id)->avg('cost_price'));
        // Receiving twice changes nothing.
        $this->assertNotNull($this->rpc($this->adminB, $this->b, 'receive_stock_transfer', ['_transfer_id' => $id])['error']);
        $this->assertSame(10, $this->stock($this->b, 'Charger'));

        foreach ([$this->a, $this->b] as $shop) {
            $rows = $this->rpc($this->owner, null, 'stock_reconciliation_report', ['p_shop_id' => $shop->id])['data'];
            foreach ($rows as $row) {
                $expected = $shop->id === $this->a->id ? ($row['product_name'] === 'Charger' ? -10 : -1) : ($row['product_name'] === 'Charger' ? 10 : 1);
                $this->assertSame($expected, $row['transfer_qty']);
            }
        }
        // Stock ledger: ten out of A, ten into B.
        $this->assertSame(10.0, (float) DB::table('inventory_ledger')->where('shop_id', $this->a->id)->where('product_id', $this->charger->id)->sum('quantity_out'));
        $this->assertSame(10.0, (float) DB::table('inventory_ledger')->where('shop_id', $this->b->id)->where('product_id', $copy->id)->sum('quantity_in'));
        $this->assertSame(10.0, (float) DB::table('inventory_ledger')->where('shop_id', $this->b->id)->where('product_id', $copy->id)->orderByDesc('created_at')->orderByDesc('id')->value('running_balance'));

        // Sending it back reuses A's own product and the same phone record.
        $original = $this->unit('111111111111111', $this->a);
        $back = $this->rpc($this->adminB, $this->b, 'send_stock_transfer', ['_payload' => ['from_shop' => $this->b->id, 'to_shop' => $this->a->id,
            'items' => [['product_id' => $copy->id, 'quantity' => 4], ['stock_item_id' => $this->unit('111111111111111', $this->b)]]]]);
        $this->assertNull($back['error'], json_encode($back));
        $this->assertNull($this->rpc($this->adminA, $this->a, 'receive_stock_transfer', ['_transfer_id' => $back['data']['id']])['error']);
        $this->assertSame(14, $this->stock($this->a, 'Charger'));
        $this->assertSame(2, $this->stock($this->a, 'Phone X'));
        $this->assertSame(6, $this->stock($this->b, 'Charger'));
        $this->assertSame($original, $this->unit('111111111111111', $this->a));
        $this->assertSame(1, DB::table('products')->where('shop_id', $this->a->id)->where('name', 'Charger')->count());

        $history = DB::table('activity_logs')->where('category', 'stock')->orderBy('created_at')->pluck('summary')->implode("\n");
        $this->assertStringContainsString('Sent stock to another shop · ST-000001 · Alpha → Beta · 11 unit(s)', $history);
        $this->assertStringContainsString('Received stock from another shop · ST-000002 · Beta → Alpha', $history);
    }

    public function test_cancel_returns_stock_and_limits_are_enforced(): void
    {
        // Sales staff cannot move stock; a shop cannot send from another shop.
        $this->assertNotNull($this->send([['product_id' => $this->charger->id, 'quantity' => 1]], $this->sellerA)['error']);
        $this->assertNotNull($this->rpc($this->adminB, $this->b, 'send_stock_transfer', ['_payload' => ['from_shop' => $this->a->id, 'to_shop' => $this->b->id,
            'items' => [['product_id' => $this->charger->id, 'quantity' => 1]]]])['error']);
        $this->assertNotNull($this->rpc($this->adminA, $this->a, 'transfer_available_stock', ['_from_shop' => $this->b->id])['error']);
        // More than there is: nothing moves at all.
        $too = $this->send([['stock_item_id' => $this->unit('111111111111111', $this->a)], ['product_id' => $this->charger->id, 'quantity' => 21]]);
        $this->assertNotNull($too['error']);
        $this->assertSame(2, $this->stock($this->a, 'Phone X'));
        $this->assertSame(0, DB::table('stock_transfers')->count());
        $this->assertNotNull($this->send([['product_id' => $this->charger->id, 'quantity' => 1]], null, $this->a)['error']);

        $available = $this->rpc($this->adminA, $this->a, 'transfer_available_stock', ['_from_shop' => $this->a->id]);
        $this->assertSame([20, 2], array_column($available['data'], 'quantity'), json_encode($available));

        $id = $this->send([['product_id' => $this->charger->id, 'quantity' => 5]])['data']['id'];
        $this->assertSame(15, $this->stock($this->a, 'Charger'));
        $this->assertNull($this->rpc($this->adminB, $this->b, 'cancel_stock_transfer', ['_transfer_id' => $id, '_reason' => 'wrong item'])['error']);
        $this->assertSame(20, $this->stock($this->a, 'Charger'));
        $this->assertNotNull($this->rpc($this->adminB, $this->b, 'receive_stock_transfer', ['_transfer_id' => $id])['error']);
        $this->assertSame(0, $this->stock($this->b, 'Charger'));
    }

    public function test_variants_and_expiry_lots_travel_with_the_units(): void
    {
        $this->actingAs($this->adminA);
        $cream = Product::create(['shop_id' => $this->a->id, 'name' => 'Cream', 'track_type' => 'quantity', 'selling_price' => 200, 'cost_price' => 100, 'has_expiry' => true]);
        $group = \App\Models\VariantGroup::create(['shop_id' => $this->a->id, 'product_id' => $cream->id, 'capacity' => '50ml']);
        $variant = \App\Models\ProductVariant::create(['shop_id' => $this->a->id, 'product_id' => $cream->id, 'variant_group_id' => $group->id, 'capacity' => '50ml', 'color' => 'White']);
        $lot = fn (string $no, string $expiry) => \App\Models\InventoryBatch::create(['shop_id' => $this->a->id, 'product_id' => $cream->id,
            'batch_number' => $no, 'expiry_date' => $expiry, 'unit_cost' => 100, 'quantity_received' => 3, 'status' => 'active'])->id;
        $late = $lot('L-LATE', '2028-01-01');
        $soon = $lot('L-SOON', '2027-02-01');
        foreach ([$late, $late, $late, $soon, $soon, $soon] as $batch) {
            StockItem::create(['shop_id' => $this->a->id, 'product_id' => $cream->id, 'variant_id' => $variant->id, 'batch_id' => $batch, 'barcode' => 'CR', 'cost_price' => 100, 'status' => 'in_stock']);
        }

        $sent = $this->send([['product_id' => $cream->id, 'variant_id' => $variant->id, 'quantity' => 4]]);
        $this->assertNull($sent['error'], json_encode($sent));
        $got = $this->rpc($this->owner, null, 'receive_stock_transfer', ['_transfer_id' => $sent['data']['id']]);
        $this->assertNull($got['error'], json_encode($got));

        $units = DB::table('stock_items as s')->join('inventory_batches as b', 'b.id', '=', 's.batch_id')
            ->join('product_variants as v', 'v.id', '=', 's.variant_id')->join('products as p', 'p.id', '=', 's.product_id')
            ->where('s.shop_id', $this->b->id)->where('b.shop_id', $this->b->id)->where('v.shop_id', $this->b->id)->where('p.shop_id', $this->b->id)
            ->where('v.capacity', '50ml')->orderBy('b.expiry_date')->pluck('b.batch_number')->all();
        // The lot that expires first left first, and kept its date.
        $this->assertSame(['L-SOON', 'L-SOON', 'L-SOON', 'L-LATE'], $units);
        $this->assertSame(1, (int) DB::table('products')->where('shop_id', $this->b->id)->where('name', 'Cream')->value('has_expiry'));
    }

    public function test_a_suspended_shop_takes_no_new_entries(): void
    {
        $cash = Account::create(['shop_id' => $this->a->id, 'name' => 'Cash', 'account_type' => 'cash', 'status' => 'active', 'opening_balance' => 1000, 'current_balance' => 1000]);
        $this->a->update(['status' => 'suspended']);
        $unit = $this->unit('111111111111111', $this->a);

        foreach ([
            ['complete_pos_sale', ['_payload' => ['invoice_no' => 'X-1', 'paid_amount' => 15000, 'items' => [['product_id' => $this->phone->id, 'stock_item_id' => $unit, 'quantity' => 1, 'unit_price' => 15000]],
                'payments' => [['account_id' => $cash->id, 'amount' => 15000]]]]],
            ['post_expense', ['_date' => now()->toDateString(), '_category' => 'Rent', '_amount' => 10, '_account_id' => $cash->id]],
            ['post_cash_transaction', ['p_kind' => 'cash_out', 'p_account_id' => $cash->id, 'p_amount' => 10]],
            ['send_stock_transfer', ['_payload' => ['from_shop' => $this->a->id, 'to_shop' => $this->b->id, 'items' => [['stock_item_id' => $unit]]]]],
        ] as [$name, $args]) {
            foreach ([$this->adminA, $this->owner] as $user) {
                $this->assertNotNull($this->rpc($user, $this->a, $name, $args)['error'], "$name went through in a suspended shop");
            }
        }
        $this->assertSame(2, $this->stock($this->a, 'Phone X'));
        $this->assertSame(0, DB::table('sales')->count() + DB::table('expenses')->count() + DB::table('transactions')->count());
    }
}
