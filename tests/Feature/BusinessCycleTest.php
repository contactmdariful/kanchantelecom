<?php

namespace Tests\Feature;

use App\Models\{Account, Customer, DamagedItem, Due, DueCollection, PersonalLedgerPerson, Product, Purchase, PurchaseItem, Sale, SaleItem, SaleItemStockAllocation, SalesReturn, Shop, StockItem, Supplier, User, UserActiveShop, UserShopRole};
use App\Services\Db\QueryExecutor;
use App\Services\Db\RpcDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BusinessCycleTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;
    private User $admin;
    private Account $cash;
    private Customer $customer;
    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = Shop::create(['name' => 'S', 'code' => 'S1', 'slug' => 's1', 'status' => 'active']);
        $this->admin = User::create(['name' => 'a', 'email' => 'a@t.test', 'password' => Hash::make('secret123')]);
        UserShopRole::create(['user_id' => $this->admin->id, 'shop_id' => $this->shop->id, 'role' => 'shop_admin', 'status' => 'active']);
        UserActiveShop::create(['user_id' => $this->admin->id, 'shop_id' => $this->shop->id]);
        $this->actingAs($this->admin);
        $this->cash = Account::create(['name' => 'Cash', 'account_type' => 'cash', 'opening_balance' => 100000, 'current_balance' => 100000]);
        $this->customer = Customer::create(['name' => 'Rahim', 'phone' => '01700000000']);
        $this->supplier = Supplier::create(['name' => 'Dealer', 'phone' => '01800000000']);
    }

    private function rpc(string $fn, array $args): mixed
    {
        $r = app(RpcDispatcher::class)->dispatch($fn, $args, $this->admin->id);
        $this->assertNull($r['error'], $fn.': '.json_encode($r['error']));

        return $r['data'];
    }

    private function insert(string $table, array $payload): array
    {
        $r = app(QueryExecutor::class)->run(['table' => $table, 'action' => 'insert', 'select' => '*', 'single' => true, 'payload' => $payload]);
        $this->assertNull($r['error'], $table.': '.json_encode($r['error']));

        return $r['data'];
    }

    private function cashBalance(): float
    {
        return (float) $this->cash->fresh()->current_balance;
    }

    private function phoneWithStock(int $units): array
    {
        $p = $this->insert('products', ['name' => 'Phone '.uniqid(), 'selling_price' => 1500, 'purchase_price' => 1000, 'cost_price' => 1000, 'track_type' => 'imei', 'product_type' => 'mobile']);
        $ids = [];
        for ($i = 0; $i < $units; $i++) {
            $ids[] = $this->insert('stock_items', ['product_id' => $p['id'], 'imei1' => uniqid(), 'barcode' => uniqid(), 'cost_price' => 1000, 'status' => 'in_stock'])['id'];
        }

        return [$p, $ids];
    }

    private function sell(array $product, string $stockId, float $paid): Sale
    {
        $r = $this->rpc('complete_pos_sale', ['_payload' => [
            'invoice_no' => 'T'.uniqid(), 'customer_id' => $this->customer->id, 'paid_amount' => $paid, 'customer_paid' => $paid,
            'items' => [['product_id' => $product['id'], 'stock_item_id' => $stockId, 'quantity' => 1, 'unit_price' => 1500]],
            'payments' => $paid > 0 ? [['account_id' => $this->cash->id, 'amount' => $paid]] : [],
        ]]);

        return Sale::find($r['sale_id']);
    }

    public function test_products_get_sequential_codes(): void
    {
        [$a] = $this->phoneWithStock(0);
        [$b] = $this->phoneWithStock(0);
        $this->assertSame([1, 'PRD-000001'], [$a['item_code'], $a['product_code']]);
        $this->assertSame([2, 'PRD-000002'], [$b['item_code'], $b['product_code']]);
    }

    public function test_new_shop_gets_walkin_customer(): void
    {
        $this->assertSame(1, Customer::withoutGlobalScopes()->where('shop_id', $this->shop->id)->where('is_system', true)->count());
    }

    public function test_sale_damaged_return_then_void(): void
    {
        [$p, [$unit]] = $this->phoneWithStock(1);
        $sale = $this->sell($p, $unit, 1000);
        $this->assertSame(101000.0, $this->cashBalance());
        $item = SaleItem::where('sale_id', $sale->id)->first();

        $args = ['_payload' => ['sale_id' => $sale->id, 'reason' => 'broken',
            'return_items' => [['sale_item_id' => $item->id, 'stock_item_id' => $unit, 'quantity' => 1, 'unit_price' => 1500, 'return_price' => 1500, 'condition' => 'damaged']],
            'payments' => [['account_id' => $this->cash->id, 'amount' => -1000]]]];
        $ret = $this->rpc('process_return_exchange', $args);

        $this->assertSame(100000.0, $this->cashBalance());
        $this->assertSame('damaged', StockItem::find($unit)->status);
        $this->assertSame(1, DamagedItem::count());
        $this->assertSame('RET-0001', SalesReturn::first()->business_return_no);
        $this->assertEquals(0, Due::where('sale_id', $sale->id)->value('remaining_amount'));

        $again = app(RpcDispatcher::class)->dispatch('process_return_exchange', $args, $this->admin->id);
        $this->assertNotNull($again['error'], 'second return must be refused');

        $this->rpc('void_return_exchange', ['_return_id' => $ret['return_id'], '_reason' => 'mistake']);
        $sale = $sale->fresh();
        $this->assertEquals([1500, 1000, 500, 'confirmed'], [(float) $sale->total_amount, (float) $sale->paid_amount, (float) $sale->due_amount, $sale->status]);
        $this->assertSame(101000.0, $this->cashBalance());
        $this->assertEquals(500, Due::where('sale_id', $sale->id)->value('remaining_amount'));
        $this->assertSame('sold', StockItem::find($unit)->status);
        $this->assertSame(0, DamagedItem::count());
        $this->assertSame(1, SaleItemStockAllocation::where('sale_id', $sale->id)->count());
    }

    public function test_damaged_return_can_be_put_back_into_stock(): void
    {
        [$p, [$unit]] = $this->phoneWithStock(1);
        $sale = $this->sell($p, $unit, 1000);
        $item = SaleItem::where('sale_id', $sale->id)->first();
        $this->rpc('process_return_exchange', ['_payload' => ['sale_id' => $sale->id,
            'return_items' => [['sale_item_id' => $item->id, 'stock_item_id' => $unit, 'quantity' => 1, 'unit_price' => 1500, 'return_price' => 1500, 'condition' => 'damaged']],
            'payments' => [['account_id' => $this->cash->id, 'amount' => -1000]]]]);

        $this->rpc('restore_damaged_item', ['_stock_item_id' => $unit]);

        $this->assertSame('in_stock', StockItem::find($unit)->status);
        $this->assertSame(0, DamagedItem::count());
        $this->assertSame('good', \App\Models\ReturnItem::first()->condition);
        $again = app(RpcDispatcher::class)->dispatch('restore_damaged_item', ['_stock_item_id' => $unit], $this->admin->id);
        $this->assertNotNull($again['error']);
    }

    public function test_data_version_changes_only_when_data_changes(): void
    {
        \App\Services\DataVersion::flush();
        $before = \App\Services\DataVersion::current();
        \App\Models\Account::withoutShopScope()->get();
        \App\Services\DataVersion::flush();
        $this->assertSame($before, \App\Services\DataVersion::current());

        $this->phoneWithStock(1);
        \App\Services\DataVersion::flush();
        $this->assertNotSame($before, \App\Services\DataVersion::current());
    }

    public function test_cancel_sale_restores_stock_money_and_due(): void
    {
        [$p, [$unit]] = $this->phoneWithStock(1);
        $sale = $this->sell($p, $unit, 1000);
        $this->rpc('cancel_sale', ['_sale_id' => $sale->id]);

        $this->assertSame(100000.0, $this->cashBalance());
        $this->assertSame('in_stock', StockItem::find($unit)->status);
        $this->assertSame('resolved', Due::where('sale_id', $sale->id)->value('status'));
    }

    public function test_installment_payment_and_reconciliation_save(): void
    {
        [$p, [$unit]] = $this->phoneWithStock(1);
        $sale = $this->sell($p, $unit, 500);
        $inst = $this->insert('installments', ['sale_id' => $sale->id, 'customer_id' => $this->customer->id, 'total_amount' => 1000, 'remaining_amount' => 1000]);
        $this->insert('installment_payments', ['installment_id' => $inst['id'], 'amount' => 200, 'account_id' => $this->cash->id]);
        $this->insert('reconciliations', ['account_id' => $this->cash->id, 'system_balance' => 100500, 'actual_balance' => 100500, 'difference' => 0, 'status' => 'matched']);
        $this->insert('warranty_claims', ['stock_item_id' => $unit, 'issue_description' => 'x', 'status' => 'service_pending']);
    }

    public function test_damage_and_scrap(): void
    {
        [, [$unit]] = $this->phoneWithStock(1);
        $r = $this->rpc('mark_item_damaged', ['_stock_item_id' => $unit, '_reason' => 'fell']);
        $this->assertSame('damaged', StockItem::find($unit)->status);
        $this->rpc('scrap_damaged_item', ['_damaged_item_id' => DamagedItem::first()->id, '_stock_item_id' => $unit]);
        $this->assertSame('scrapped', StockItem::find($unit)->status);
    }

    public function test_ledger_and_cash(): void
    {
        $person = $this->insert('personal_ledger_people', ['name' => 'Karim', 'phone' => '019']);
        $mk = fn (string $type, float $amt) => $this->rpc('create_personal_ledger_transaction', ['p_person_id' => $person['id'], 'p_transaction_type' => $type, 'p_amount' => $amt, 'p_account_id' => $this->cash->id]);
        $bal = fn () => (float) PersonalLedgerPerson::find($person['id'])->current_balance;

        $dep = $mk('deposit', 5000);
        $mk('withdraw', 2000);
        $mk('hawlat_given', 4000);
        $this->assertSame(-1000.0, $bal());
        $this->assertSame(99000.0, $this->cashBalance());

        $this->rpc('void_personal_ledger_transaction', ['p_transaction_id' => $dep['ledger_transaction_id'], 'p_reason' => 'x']);
        $this->assertSame(-6000.0, $bal());
        $this->assertSame(94000.0, $this->cashBalance());

        $c = $this->rpc('post_cash_transaction', ['p_kind' => 'cash_out', 'p_account_id' => $this->cash->id, 'p_amount' => 1000]);
        $this->assertSame(93000.0, $this->cashBalance());
        $exp = $this->rpc('post_expense', ['_category' => 'Tea', '_amount' => 100, '_date' => '2026-12-01', '_account_id' => $this->cash->id, '_note' => null]);
        $this->assertSame(92900.0, $this->cashBalance());
        $id = is_array($exp) ? ($exp['expense_id'] ?? $exp['id']) : $exp;
        $this->rpc('void_expense', ['_expense_id' => $id, '_reason' => 'x']);
        $this->rpc('void_cash_transaction', ['p_transaction_id' => $c['transaction_id'], 'p_reason' => 'x']);
        $this->assertSame(94000.0, $this->cashBalance());
    }

    public function test_purchase_payment_and_cancel(): void
    {
        [$p] = $this->phoneWithStock(0);
        $id = $this->rpc('create_quick_purchase', ['_payload' => [
            'shop_id' => $this->shop->id, 'supplier_id' => $this->supplier->id,
            'items' => [['product_id' => $p['id'], 'quantity' => 2, 'unit_cost' => 1000, 'units' => [['imei1' => 'A1'], ['imei1' => 'A2']]]],
            'payments' => [['account_id' => $this->cash->id, 'amount' => 500]],
        ]]);
        $id = is_array($id) ? ($id['purchase_id'] ?? reset($id)) : $id;

        $this->assertSame(99500.0, $this->cashBalance());
        $this->assertSame(2, StockItem::where('purchase_id', $id)->count());
        $this->assertEquals(1500, $this->rpc('get_supplier_balance', ['_supplier_id' => $this->supplier->id]));

        $this->rpc('cancel_purchase', ['_purchase_id' => $id]);
        $this->assertSame(100000.0, $this->cashBalance());
        $this->assertSame(0, StockItem::where('purchase_id', $id)->count());
        $this->assertEquals(0, $this->rpc('get_supplier_balance', ['_supplier_id' => $this->supplier->id]));
    }

    public function test_stock_views_answer_the_product_screens(): void
    {
        [$product] = $this->phoneWithStock(3);
        foreach (['v_inventory_current_stock', 'v_batch_expiry_status'] as $view) {
            $r = app(QueryExecutor::class)->run(['table' => $view, 'action' => 'select', 'select' => '*', 'filters' => [['col' => 'shop_id', 'op' => 'eq', 'value' => $this->shop->id]]]);
            $this->assertNull($r['error'], $view.': '.json_encode($r['error']));
            if ($view === 'v_inventory_current_stock') {
                $this->assertEquals(3, collect($r['data'])->firstWhere('product_id', $product['id'])['available_stock']);
            }
        }
    }

    public function test_reports_can_filter_on_embedded_rows(): void
    {
        $this->rpc('post_expense', ['_category' => 'Tea', '_amount' => 100, '_date' => '2026-12-01', '_account_id' => $this->cash->id, '_note' => null]);
        foreach (['cash' => 1, 'bank' => 0] as $type => $expected) {
            $r = app(QueryExecutor::class)->run(['table' => 'transactions', 'action' => 'select', 'select' => 'amount, accounts!inner(account_type)', 'count' => 'exact',
                'filters' => [['col' => 'accounts.account_type', 'op' => 'eq', 'value' => $type]]]);
            $this->assertNull($r['error'], json_encode($r['error']));
            $this->assertCount($expected, $r['data']);
            $this->assertSame($expected, $r['count']);
        }
    }

    public function test_nested_and_aliased_embeds_return_data(): void
    {
        [$product, $units] = $this->phoneWithStock(1);
        $r = app(QueryExecutor::class)->run(['table' => 'stock_items', 'action' => 'select', 'select' => 'id, unit:products!inner(name)']);
        $this->assertSame($product['name'], $r['data'][0]['unit']['name'], json_encode($r));
        $this->insert('damaged_items', ['stock_item_id' => $units[0], 'reason' => 'broken']);
        $r = app(QueryExecutor::class)->run(['table' => 'damaged_items', 'action' => 'select', 'select' => 'id, stock_items(barcode, products(name))']);
        $this->assertNull($r['error'], json_encode($r['error']));
        $this->assertSame($product['name'], $r['data'][0]['stock_items']['products']['name']);
    }

    private function buy(Product|array $p, float $paid): string
    {
        return $this->rpc('create_quick_purchase', ['_payload' => ['shop_id' => $this->shop->id, 'supplier_id' => $this->supplier->id,
            'payments' => [['account_id' => $this->cash->id, 'amount' => $paid]],
            'items' => [['product_id' => $p['id'], 'quantity' => 2, 'unit_cost' => 1000, 'selling_price' => 1500, 'entries' => [['imei1' => uniqid()], ['imei1' => uniqid()]]]]]]);
    }

    public function test_edit_purchase_then_cancel_returns_all_money(): void
    {
        [$p] = $this->phoneWithStock(0);
        $id = $this->buy($p, 500);
        $this->rpc('edit_purchase', ['_purchase_id' => $id, '_paid_amount' => 800]);
        $this->assertSame(99200.0, $this->cashBalance());
        $this->rpc('cancel_purchase', ['_purchase_id' => $id]);
        $this->assertSame(100000.0, $this->cashBalance());
    }

    public function test_supplier_return_and_cancel(): void
    {
        [$p] = $this->phoneWithStock(0);
        $this->buy($p, 2000);
        $ret = $this->rpc('pur_post_product_return', ['_payload' => ['shop_id' => $this->shop->id, 'supplier_id' => $this->supplier->id,
            'settlement_type' => 'cash_refund', 'refund_account_id' => $this->cash->id,
            'items' => [['product_id' => $p['id'], 'quantity' => 1, 'unit_cost' => 1000]]]]);
        $this->assertSame(99000.0, $this->cashBalance());
        $this->assertSame(1, StockItem::where('status', 'in_stock')->count());
        $this->rpc('pur_list_returns', ['_shop_id' => $this->shop->id]);
        $this->rpc('pur_return_detail', ['_id' => $ret, '_return_id' => $ret]);
        $this->rpc('pur_cancel_return', ['_return_id' => $ret, '_reason' => 'x']);
        $this->assertSame(98000.0, $this->cashBalance());
        $this->assertSame(2, StockItem::where('status', 'in_stock')->count());
        $this->rpc('pur_post_return', ['_shop_id' => $this->shop->id, '_supplier_id' => $this->supplier->id, '_grn_id' => null, '_reason' => 'bad',
            '_items' => [['product_id' => $p['id'], 'quantity' => 1, 'unit_cost' => 1000]]]);
    }

    public function test_due_collection_and_reversal(): void
    {
        [, $units] = $this->phoneWithStock(1);
        $unit = StockItem::find($units[0]);
        $this->rpc('complete_pos_sale', ['_payload' => ['invoice_no' => 'D1', 'customer_id' => $this->customer->id, 'paid_amount' => 500, 'customer_paid' => 500,
            'payments' => [['account_id' => $this->cash->id, 'amount' => 500]],
            'items' => [['product_id' => $unit->product_id, 'stock_item_id' => $unit->id, 'quantity' => 1, 'unit_price' => 1500]]]]);
        $this->rpc('collect_customer_bulk_due', ['_customer_id' => $this->customer->id, '_amount' => 400, '_account_id' => $this->cash->id]);
        $this->assertSame(100900.0, $this->cashBalance());
        $this->rpc('reverse_due_collection', ['_collection_id' => DueCollection::first()->id, '_reason' => 'x']);
        $this->assertSame(100500.0, $this->cashBalance());
    }

    public function test_stock_adjustment_and_opening_stock(): void
    {
        [$p] = $this->phoneWithStock(0);
        $this->rpc('inv_set_opening_stock', ['_shop_id' => $this->shop->id, '_product_id' => $p['id'], '_quantity' => 3, '_unit_cost' => 1000, '_opening_date' => '2026-12-01', '_notes' => null]);
        $this->rpc('inv_adjust_stock', ['_shop_id' => $this->shop->id, '_product_id' => $p['id'], '_direction' => 'decrease', '_reason' => 'loss', '_quantity' => 1, '_unit_cost' => 1000, '_notes' => null]);
    }

    public function test_paging_never_skips_or_repeats_stock_with_equal_timestamps(): void
    {
        [$p] = $this->phoneWithStock(0);
        $rows = [];
        for ($i = 0; $i < 2500; $i++) {
            $rows[] = ['id' => (string) \Illuminate\Support\Str::uuid(), 'shop_id' => $this->shop->id, 'product_id' => $p['id'], 'status' => 'in_stock', 'created_at' => '2026-12-01 10:00:00'];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            \Illuminate\Support\Facades\DB::table('stock_items')->insert($chunk);
        }
        $seen = [];
        for ($page = 0; $page < 3; $page++) {
            $r = app(QueryExecutor::class)->run(['table' => 'stock_items', 'action' => 'select', 'select' => 'id, status', 'order' => [['col' => 'created_at', 'ascending' => false]], 'range' => [$page * 1000, $page * 1000 + 999]]);
            $this->assertNull($r['error'], json_encode($r['error']));
            foreach ($r['data'] as $row) {
                $seen[$row['id']] = true;
            }
        }
        $this->assertCount(2500, $seen);
    }

    public function test_paged_reports_run(): void
    {
        $this->phoneWithStock(1);
        $this->rpc('get_erp_sales_report', ['_shop_id' => $this->shop->id]);
        $this->rpc('list_customers_with_balance', ['_shop_id' => $this->shop->id]);
        $this->rpc('pur_list_returns', ['_shop_id' => $this->shop->id]);
    }

    public function test_stock_history_records_units_entering_and_leaving(): void
    {
        [$p] = $this->phoneWithStock(0);
        $rows = fn (string $type) => \App\Models\InventoryLedger::where('product_id', $p['id'])->where('txn_type', $type)->count();

        $id = $this->buy($p, 500);
        $this->assertSame(2, $rows('purchase'));

        StockItem::where('purchase_id', $id)->limit(1)->get()->first()->update(['status' => 'damaged']);
        $this->assertSame(1, $rows('damage'));
        StockItem::where('purchase_id', $id)->where('status', 'damaged')->update(['status' => 'in_stock']);
        $this->assertSame(1, $rows('stock_adjustment'));

        $this->rpc('cancel_purchase', ['_purchase_id' => $id]);
        $this->assertSame(2, $rows('manual_correction'));
    }

    public function test_ordered_pages_work_on_tables_without_an_id(): void
    {
        $r = app(QueryExecutor::class)->run(['table' => 'supplier_purchase_balances', 'action' => 'select', 'select' => '*', 'limit' => 5]);
        $this->assertNull($r['error'], json_encode($r['error']));
    }

    public function test_inactive_shop_and_category_cycles_are_blocked(): void
    {
        $a = $this->insert('categories', ['name' => 'A', 'slug' => 'a']);
        $b = $this->insert('categories', ['name' => 'B', 'slug' => 'b', 'parent_id' => $a['id']]);
        $run = fn (array $spec) => app(QueryExecutor::class)->run($spec);
        $loop = $run(['table' => 'categories', 'action' => 'update', 'payload' => ['parent_id' => $b['id']], 'filters' => [['col' => 'id', 'op' => 'eq', 'value' => $a['id']]]]);

        Shop::whereKey($this->shop->id)->update(['status' => 'suspended']);
        $new = $run(['table' => 'customers', 'action' => 'insert', 'payload' => ['name' => 'X', 'phone' => '01900000000']]);
        $edit = $run(['table' => 'customers', 'action' => 'update', 'payload' => ['name' => 'Y'], 'filters' => [['col' => 'id', 'op' => 'eq', 'value' => $this->customer->id]]]);

        $this->assertNotNull($new['error']);
        $this->assertNotNull($edit['error']);
        $this->assertSame('Rahim', $this->customer->fresh()->name);
        $this->assertNull(\App\Models\Category::withoutGlobalScopes()->find($a['id'])->parent_id, json_encode($loop));
    }

    public function test_atomic_batch_saves_everything_or_nothing(): void
    {
        $other = Account::create(['name' => 'Bank', 'account_type' => 'bank', 'opening_balance' => 0, 'current_balance' => 0]);
        $leg = fn (string $account, string $type, float $amount) => ['table' => 'transactions', 'action' => 'insert',
            'payload' => ['account_id' => $account, 'amount' => $amount, 'type' => $type, 'reference_type' => 'transfer_out']];

        $this->rpc('atomic_batch', ['_ops' => [$leg($this->cash->id, 'debit', 700), $leg($other->id, 'credit', 700)]]);
        $this->assertSame(99300.0, $this->cashBalance());
        $this->assertSame(700.0, (float) $other->fresh()->current_balance);

        $r = app(RpcDispatcher::class)->dispatch('atomic_batch', ['_ops' => [
            $leg($this->cash->id, 'debit', 100),
            ['table' => 'purchases', 'action' => 'update', 'payload' => ['paid_amount' => 1], 'filters' => [['col' => 'id', 'op' => 'eq', 'value' => 'missing']]],
        ]], $this->admin->id);
        $this->assertNotNull($r['error']);
        $this->assertSame(99300.0, $this->cashBalance());

        $rows = $this->rpc('atomic_batch', ['_ops' => [
            ['table' => 'reconciliations', 'action' => 'insert', 'payload' => ['account_id' => $this->cash->id, 'system_balance' => 99300, 'actual_balance' => 99400, 'difference' => 100, 'status' => 'adjusted']],
            ['table' => 'transactions', 'action' => 'insert', 'payload' => ['account_id' => $this->cash->id, 'amount' => 100, 'type' => 'credit', 'reference_type' => 'reconciliation', 'reference_id' => '$ref:0.id']],
        ]]);
        $this->assertSame($rows[0]['id'], $rows[1]['reference_id']);
        $this->assertSame(99400.0, $this->cashBalance());
    }

    public function test_temporary_password_command(): void
    {
        $old = $this->admin->password;
        $this->artisan('user:temp-password', ['email' => 'a@t.test'])->assertSuccessful();
        $this->assertNotSame($old, $this->admin->fresh()->password);
    }
}
