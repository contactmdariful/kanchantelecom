<?php

namespace Tests\Feature;

use App\Models\{Account, InventoryBatch, InventoryLedger, Product, PurchaseItem, SaleItem, Shop, StockItem, Supplier, User, UserActiveShop, UserShopRole};
use App\Services\BdDate;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExpiryTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;
    private Supplier $supplier;
    private Account $account;

    private function rpc(string $name, array $args, bool $ok = true): mixed
    {
        $body = $this->postJson("/api/db/rpc/{$name}", ['args' => $args])->json();
        $this->assertSame($ok, empty($body['error']), $name.': '.json_encode($body));

        return $ok ? $body['data'] : $body['error']['message'];
    }

    private function setUpShop(): void
    {
        $user = User::create(['name' => 'a', 'email' => 'a@t.test', 'password' => Hash::make('secret123')]);
        $this->shop = Shop::create(['code' => 'w', 'name' => 'W', 'status' => 'active']);
        UserShopRole::create(['user_id' => $user->id, 'shop_id' => $this->shop->id, 'role' => 'shop_admin', 'status' => 'active']);
        UserActiveShop::create(['user_id' => $user->id, 'shop_id' => $this->shop->id]);
        Sanctum::actingAs($user);
        $this->account = Account::create(['shop_id' => $this->shop->id, 'name' => 'Cash', 'type' => 'cash', 'opening_balance' => 10000, 'current_balance' => 10000]);
        $this->supplier = Supplier::create(['shop_id' => $this->shop->id, 'name' => 'Acme', 'phone' => '017']);
    }

    private function day(int $offset): string
    {
        return Carbon::parse(BdDate::today())->addDays($offset)->toDateString();
    }

    private function buy(Product $p, int $qty, array $extra = []): string
    {
        return $this->rpc('create_quick_purchase', ['_payload' => [
            'shop_id' => $this->shop->id, 'supplier_id' => $this->supplier->id, 'date' => BdDate::today(), 'payments' => [],
            'items' => [['product_id' => $p->id, 'quantity' => $qty, 'unit_cost' => 10] + $extra],
        ]]);
    }

    private function sell(Product $p, int $qty, ?string $unit = null): void
    {
        $this->rpc('complete_pos_sale', ['_payload' => [
            'shop_id' => $this->shop->id, 'invoice_no' => 'POS-TEMP-'.uniqid(), 'sale_type' => 'cash', 'subtotal' => 20 * $qty, 'total_amount' => 20 * $qty, 'paid_amount' => 20 * $qty,
            'items' => [['product_id' => $p->id, 'stock_item_id' => $unit, 'quantity' => $qty, 'unit_price' => 20]],
            'payments' => [['account_id' => $this->account->id, 'amount' => 20 * $qty]],
        ]]);
    }

    private function lots(Product $p): array
    {
        return collect($this->rpc('get_expiry_monitor', ['_shop_id' => $this->shop->id, '_product_id' => $p->id, '_limit' => 50]))->keyBy('expiry_date')->all();
    }

    private function product(array $a = []): Product
    {
        return Product::create($a + ['shop_id' => $this->shop->id, 'name' => 'Card', 'has_expiry' => true, 'expiry_alert_days' => 3, 'track_type' => 'quantity']);
    }

    private function ledgerNet(Product $p): float
    {
        return (float) InventoryLedger::withoutShopScope()->where('product_id', $p->id)->selectRaw('SUM(quantity_in - quantity_out) as n')->value('n');
    }

    public function test_lots_follow_the_units_and_the_products_own_warning_days(): void
    {
        $this->setUpShop();
        $p = $this->product();

        $this->buy($p, 2, ['manufacturing_date' => BdDate::today(), 'expiry_date' => $this->day(10)]);
        $this->buy($p, 3, ['expiry_date' => $this->day(2)]);
        $late = StockItem::whereIn('batch_id', InventoryBatch::where('expiry_date', $this->day(10))->pluck('id'))->value('id');

        $lots = $this->lots($p);
        $this->assertSame('fresh', $lots[$this->day(10)]['status']);           // 3 day warning, not 30
        $this->assertSame('nearing_expiry', $lots[$this->day(2)]['status']);
        $this->assertSame('Acme', $lots[$this->day(2)]['supplier_name']);
        $this->assertEquals(5, $this->ledgerNet($p));

        // The till picked a later unit; the earliest expiry still leaves first.
        $this->sell($p, 2, $late);
        $lots = $this->lots($p);
        $this->assertEquals(1, $lots[$this->day(2)]['quantity_on_hand']);
        $this->assertEquals(2, $lots[$this->day(10)]['quantity_on_hand']);
        $sold = SaleItem::withoutShopScope()->first();
        $this->assertSame($lots[$this->day(2)]['batch_id'], StockItem::find($sold->stock_item_id)->batch_id);

        // Sold out lot disappears from the list.
        $this->sell($p, 1, $late);
        $this->assertArrayNotHasKey($this->day(2), $this->lots($p));

        // Supplier return takes the units out of stock.
        $lot = $this->lots($p)[$this->day(10)];
        $unit = StockItem::where('batch_id', $lot['batch_id'])->where('status', 'in_stock')->value('id');
        $this->rpc('pur_post_product_return', ['_payload' => [
            'shop_id' => $this->shop->id, 'supplier_id' => $this->supplier->id, 'settlement_type' => 'credit_due',
            'items' => [['product_id' => $p->id, 'quantity' => 1, 'unit_cost' => 10, 'stock_item_ids' => [$unit]]],
        ]]);
        $this->assertEquals(1, $this->lots($p)[$this->day(10)]['quantity_on_hand']);
        $this->assertEquals(4, $this->ledgerNet($p)); // bought 5, returned 1; sales are not written to this history

        $this->rpc('update_batch_expiry', ['_batch_id' => $lot['batch_id'], '_expiry_date' => $this->day(1)]);
        $this->assertSame('nearing_expiry', $this->lots($p)[$this->day(1)]['status']);
        $this->rpc('update_batch_expiry', ['_batch_id' => $lot['batch_id'], '_expiry_date' => $this->day(-5)], false);

        $summary = $this->rpc('get_expiry_monitor_summary', ['_shop_id' => $this->shop->id]);
        $this->assertEquals(1, $summary[0]['nearing_expiry_count']);
        $view = $this->postJson('/api/db/query', ['table' => 'v_batch_expiry_status', 'action' => 'select', 'columns' => '*'])->json();
        $this->assertNotEmpty($view['data'], json_encode($view));
    }

    public function test_shelf_life_fills_the_date_and_editing_a_purchase_keeps_other_lots(): void
    {
        $this->setUpShop();
        $p = $this->product(['shelf_life_value' => 3, 'shelf_life_unit' => 'months']);
        $other = $this->product(['name' => 'Other', 'shelf_life_value' => null]);

        $this->rpc('create_quick_purchase', ['_payload' => [
            'shop_id' => $this->shop->id, 'supplier_id' => $this->supplier->id,
            'items' => [['product_id' => $other->id, 'quantity' => 1, 'unit_cost' => 10]],
        ]], false); // no date and no shelf life
        $first = $this->buy($p, 2);
        $expected = Carbon::parse(BdDate::today())->addMonthsNoOverflow(3)->toDateString();
        $this->assertEquals(2, $this->lots($p)[$expected]['quantity_on_hand']);
        $this->assertNotNull(PurchaseItem::where('purchase_id', $first)->value('batch_id'));

        // A lot dated by hand, without any ledger row of its own, must survive.
        $loose = $this->product(['name' => 'Loose']);
        StockItem::create(['shop_id' => $this->shop->id, 'product_id' => $loose->id, 'barcode' => 'L', 'status' => 'in_stock', 'cost_price' => 5]);
        StockItem::create(['shop_id' => $this->shop->id, 'product_id' => $loose->id, 'barcode' => 'L', 'status' => 'in_stock', 'cost_price' => 5]);
        $this->assertEquals(2, collect($this->rpc('list_undated_expiry_stock', ['_shop_id' => $this->shop->id]))->firstWhere('product_id', $loose->id)['quantity']);
        $this->rpc('set_stock_expiry', ['_shop_id' => $this->shop->id, '_product_id' => $loose->id, '_quantity' => 3, '_expiry_date' => $this->day(5)], false);
        $this->rpc('set_stock_expiry', ['_shop_id' => $this->shop->id, '_product_id' => $loose->id, '_quantity' => 2, '_expiry_date' => $this->day(5)]);
        $this->assertSame([], $this->rpc('list_undated_expiry_stock', ['_shop_id' => $this->shop->id]));

        $this->rpc('update_quick_purchase', ['_purchase_id' => $first, '_payload' => [
            'supplier_id' => $this->supplier->id, 'date' => BdDate::today(), 'payments' => [],
            'items' => [['product_id' => $p->id, 'quantity' => 4, 'unit_cost' => 10, 'expiry_date' => $this->day(20)]],
        ]]);
        $this->assertEquals(4, $this->lots($p)[$this->day(20)]['quantity_on_hand']);
        $this->assertCount(1, $this->lots($p));
        $this->assertEquals(2, $this->lots($loose)[$this->day(5)]['quantity_on_hand']);
        $this->assertEquals(4, $this->ledgerNet($p));

        // The migration can run again, and links units of older purchases to their lot.
        DB::table('stock_items')->where('product_id', $p->id)->update(['batch_id' => null]);
        DB::table('purchase_items')->update(['batch_id' => null]);
        (require database_path('migrations/2026_12_28_100000_add_unit_level_expiry.php'))->up();
        $this->assertEquals(4, $this->lots($p)[$this->day(20)]['quantity_on_hand']);
    }

    public function test_table_returning_summaries_come_back_as_rows(): void
    {
        $this->setUpShop();
        foreach (['get_expiry_monitor_summary', 'inv_stock_valuation', 'pur_purchase_summary', 'get_erp_financial_summary'] as $name) {
            $data = $this->rpc($name, ['_shop_id' => $this->shop->id]);
            $this->assertTrue(array_is_list($data) && count($data) === 1, $name);
        }
    }
}
