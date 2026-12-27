<?php

namespace Tests\Feature;

use App\Models\{Account, Customer, GlobalRole, Product, Shop, StockItem, Supplier, User, UserActiveShop, UserShopRole};
use App\Services\Db\QueryExecutor;
use App\Services\Db\RpcDispatcher;
use App\Services\Db\TableAccess;
use App\Services\Db\TableModelMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Two shops in one business never see or change each other's records. */
class ShopIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Shop $a;
    private Shop $b;
    private User $adminA;
    private User $adminB;
    private User $owner;
    /** @var array<string, array{product:string, account:string}> */
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Shop::create(['name' => 'Alpha', 'code' => 'A1', 'slug' => 'a1', 'status' => 'active']);
        $this->b = Shop::create(['name' => 'Beta', 'code' => 'B1', 'slug' => 'b1', 'status' => 'active']);
        $this->adminA = $this->member('a@t.test', $this->a);
        $this->adminB = $this->member('b@t.test', $this->b);
        $this->owner = User::create(['name' => 'o', 'email' => 'o@t.test', 'password' => Hash::make('secret123')]);
        GlobalRole::create(['user_id' => $this->owner->id, 'role' => 'super_admin']);
        // The owner was last working in shop B; a tab on shop A must still stay in A.
        UserActiveShop::create(['user_id' => $this->owner->id, 'shop_id' => $this->b->id]);

        $this->seedShop($this->a, $this->adminA, 'ALPHA');
        $this->seedShop($this->b, $this->adminB, 'BETAX');
    }

    private function member(string $email, Shop $shop): User
    {
        $u = User::create(['name' => $email, 'email' => $email, 'password' => Hash::make('secret123')]);
        UserShopRole::create(['user_id' => $u->id, 'shop_id' => $shop->id, 'role' => 'shop_admin', 'status' => 'active']);
        UserActiveShop::create(['user_id' => $u->id, 'shop_id' => $shop->id]);

        return $u;
    }

    private function seedShop(Shop $shop, User $user, string $tag): void
    {
        $this->actingAs($user);
        $cash = Account::create(['name' => "$tag Cash", 'account_type' => 'cash', 'status' => 'active', 'opening_balance' => 10000, 'current_balance' => 10000]);
        $customer = Customer::create(['name' => "$tag Customer", 'phone' => $tag === 'ALPHA' ? '01700000001' : '01700000002']);
        $supplier = Supplier::create(['name' => "$tag Supplier", 'phone' => $tag === 'ALPHA' ? '01800000001' : '01800000002']);
        $insert = function (string $table, array $payload) {
            $r = app(QueryExecutor::class)->run(['table' => $table, 'action' => 'insert', 'select' => '*', 'single' => true, 'payload' => $payload]);
            $this->assertNull($r['error'], $table.': '.json_encode($r['error']));

            return $r['data'];
        };
        $product = $insert('products', ['name' => "$tag Phone", 'selling_price' => 1500, 'purchase_price' => 1000, 'cost_price' => 1000, 'track_type' => 'imei', 'product_type' => 'mobile']);
        $unit = $insert('stock_items', ['product_id' => $product['id'], 'imei1' => "$tag-IMEI-1", 'barcode' => "$tag-BC", 'cost_price' => 1000, 'status' => 'in_stock']);
        $insert('stock_items', ['product_id' => $product['id'], 'imei1' => "$tag-IMEI-2", 'barcode' => "$tag-BC2", 'cost_price' => 1000, 'status' => 'in_stock']);
        $rpc = function (string $fn, array $args) use ($user) {
            $r = app(RpcDispatcher::class)->dispatch($fn, $args, $user->id);
            $this->assertNull($r['error'], $fn.': '.json_encode($r['error']));
        };
        $rpc('complete_pos_sale', ['_payload' => ['invoice_no' => "$tag-INV", 'customer_id' => $customer->id, 'paid_amount' => 500, 'customer_paid' => 500,
            'items' => [['product_id' => $product['id'], 'stock_item_id' => $unit['id'], 'quantity' => 1, 'unit_price' => 1500]],
            'payments' => [['account_id' => $cash->id, 'amount' => 500]]]]);
        $rpc('post_expense', ['_date' => now()->toDateString(), '_category' => "$tag-rent", '_amount' => 100, '_account_id' => $cash->id, '_note' => "$tag expense"]);
        $rpc('create_quick_purchase', ['_payload' => ['shop_id' => $shop->id, 'supplier_id' => $supplier->id, 'idempotency_key' => "$tag-k",
            'items' => [['product_id' => $product['id'], 'quantity' => 1, 'unit_cost' => 900, 'identifiers' => ["$tag-IMEI-3"]]], 'payments' => []]]);
        $this->made[$shop->id] = ['product' => $product['id'], 'account' => $cash->id];
    }

    /** Every id of every row belonging to the shop. */
    private function idsOf(Shop $shop): array
    {
        $ids = [$shop->id];
        foreach (DB::select('select table_name as t from information_schema.columns where table_schema = database() and column_name = ?', ['shop_id']) as $row) {
            if (in_array($row->t, ['user_active_shop', 'user_permissions'], true) || ! \Illuminate\Support\Facades\Schema::hasColumn($row->t, 'id')) {
                continue;
            }
            $ids = array_merge($ids, DB::table($row->t)->where('shop_id', $shop->id)->pluck('id')->all());
        }

        return $ids;
    }

    private function assertNothingFrom(Shop $other, string $tag, string $body, string $what, array $allow = []): void
    {
        $this->assertStringNotContainsString($tag, $body, "$what shows the other shop's records");
        foreach ($this->idsOf($other) as $id) {
            if (! in_array($id, $allow, true)) {
                $this->assertStringNotContainsString((string) $id, $body, "$what shows the other shop's id $id");
            }
        }
    }

    private function readAs(User $user, array $headers, string $label): void
    {
        Sanctum::actingAs($user);
        // Every table the app may read.
        foreach ($this->tables() as $table) {
            if (in_array($table, ['shops', 'profiles', 'global_roles', 'user_active_shop', 'store_settings'], true)) {
                continue;
            }
            $body = $this->postJson('/api/db/query', ['table' => $table, 'action' => 'select', 'select' => '*'], $headers)->getContent();
            $this->assertNothingFrom($this->b, 'BETAX', $body, "$label: table $table", [$this->b->id]);
        }

        $args = ['_shop_id' => $this->a->id, '_from' => '2000-01-01', '_to' => '2100-01-01', '_limit' => 200, '_offset' => 0, '_date' => now()->toDateString()];
        foreach (['list_customers_with_balance', 'list_suppliers_with_balance', 'get_dashboard_overview_bundle', 'get_dashboard_kpi_bundle',
            'get_dashboard_secondary_bundle', 'get_product_foundation_bundle', 'get_personal_ledger_bundle', 'get_erp_financial_summary',
            'get_erp_cash_overview', 'get_erp_sales_report', 'get_sale_items_with_cogs', 'get_monthly_profit_trend', 'inv_list_current_stock',
            'inv_list_movements', 'inv_stock_valuation', 'list_shop_products', 'list_shop_staff', 'pur_list_returns', 'pur_purchase_summary',
            'pur_supplier_purchases', 'get_expiry_monitor', 'get_expiry_monitor_summary', 'list_undated_expiry_stock', 'warranty_search',
            'search_imei_diagnostics', 'export_stock_movements', 'audit_imei_integrity', 'audit_invoice_integrity', 'audit_account_reconciliation',
            'audit_ledger_vs_physical', 'stock_reconciliation_report', 'get_cash_account_reconciliation', 'get_account_period_summary'] as $fn) {
            $res = $this->postJson("/api/db/rpc/$fn", ['args' => $args], $headers);
            $this->assertNothingFrom($this->b, 'BETAX', $res->getContent(), "$label: $fn", [$this->b->id]);
        }
    }

    private function tables(): array
    {
        $all = array_map(fn ($r) => $r->t, DB::select('select table_name as t from information_schema.tables where table_schema = database()'));

        return array_values(array_filter($all, fn ($t) => TableAccess::known($t)));
    }

    public function test_a_shop_admin_sees_only_their_shop(): void
    {
        $this->readAs($this->adminA, [], 'shop admin');
    }

    public function test_the_owner_inside_a_shop_sees_only_that_shop(): void
    {
        $this->readAs($this->owner, ['X-Shop-Id' => $this->a->id], 'owner inside shop A');
    }

    public function test_writes_from_a_tab_stay_in_that_shop(): void
    {
        Sanctum::actingAs($this->owner);
        $h = ['X-Shop-Id' => $this->a->id];

        $this->postJson('/api/db/query', ['table' => 'categories', 'action' => 'insert', 'payload' => ['name' => 'Covers', 'shop_id' => $this->b->id]], $h);
        $this->assertSame($this->a->id, DB::table('categories')->where('name', 'Covers')->value('shop_id'));

        $this->postJson('/api/db/query', ['table' => 'products', 'action' => 'update', 'payload' => ['selling_price' => 1],
            'filters' => [['col' => 'id', 'op' => 'eq', 'value' => $this->made[$this->b->id]['product']]]], $h);
        $this->assertSame(1500.0, (float) DB::table('products')->where('id', $this->made[$this->b->id]['product'])->value('selling_price'));

        // Money cannot be taken from the other shop's account.
        $this->postJson('/api/db/rpc/post_expense', ['args' => ['_date' => now()->toDateString(), '_category' => 'x', '_amount' => 50, '_account_id' => $this->made[$this->b->id]['account']]], $h);
        $this->assertSame(10400.0, (float) DB::table('accounts')->where('id', $this->made[$this->b->id]['account'])->value('current_balance'));
    }

    public function test_a_shop_admin_cannot_name_another_shop(): void
    {
        Sanctum::actingAs($this->adminA);
        $this->postJson('/api/db/rpc/current_shop_id', ['args' => []], ['X-Shop-Id' => $this->b->id])->assertJsonPath('data', null);
        $res = $this->postJson('/api/db/query', ['table' => 'products', 'action' => 'select', 'select' => '*'], ['X-Shop-Id' => $this->b->id]);
        $this->assertStringNotContainsString('BETAX', $res->getContent());
        foreach (['list_customers_with_balance', 'pur_supplier_purchases', 'inv_list_current_stock', 'get_dashboard_overview_bundle', 'get_erp_financial_summary', 'list_shop_products'] as $fn) {
            $res = $this->postJson("/api/db/rpc/$fn", ['args' => ['_shop_id' => $this->b->id, '_from' => '2000-01-01', '_to' => '2100-01-01']]);
            $this->assertStringNotContainsString('BETAX', $res->getContent(), $fn);
        }
    }

    /** Fingerprint of every row the shop owns. */
    private function snapshot(Shop $shop): array
    {
        $out = [];
        foreach (DB::select('select table_name as t from information_schema.columns where table_schema = database() and column_name = ?', ['shop_id']) as $row) {
            if (in_array($row->t, ['audit_logs', 'user_active_shop', 'rpc_error_logs'], true)) {
                continue;
            }
            $rows = DB::table($row->t)->where('shop_id', $shop->id)->get()->map(fn ($r) => json_encode($r))->sort()->values()->all();
            $out[$row->t] = count($rows).':'.md5(implode('|', $rows));
        }

        return $out;
    }

    /** Attack shop B's records from shop A, both as A's admin and as the owner working in A. */
    public function test_no_server_action_reaches_into_another_shop(): void
    {
        $b = $this->b->id;
        $first = fn (string $t) => DB::table($t)->where('shop_id', $b)->value('id');
        $sale = $first('sales');
        $product = $this->made[$b]['product'];
        $account = $this->made[$b]['account'];
        $mine = $this->made[$this->a->id]['account'];
        $customer = $first('customers');
        $supplier = $first('suppliers');
        $purchase = $first('purchases');
        $expense = $first('expenses');
        $txn = $first('transactions');
        $unit = DB::table('stock_items')->where('shop_id', $b)->where('status', 'in_stock')->value('id');
        $saleItem = $first('sale_items');

        $calls = [
            'collect_sale_due' => ['_sale_id' => $sale, '_amount' => 10, '_account_id' => $mine],
            'collect_customer_bulk_due' => ['_customer_id' => $customer, '_amount' => 10, '_account_id' => $mine],
            'cancel_sale' => ['_sale_id' => $sale],
            'edit_sale_financial' => ['_sale_id' => $sale, '_discount' => 5, '_payload' => ['sale_id' => $sale, 'discount' => 5]],
            'post_cash_transaction' => ['_payload' => ['kind' => 'cash_in', 'account_id' => $account, 'amount' => 10]],
            'void_cash_transaction' => ['_transaction_id' => $txn, '_reason' => 'x'],
            'edit_cash_transaction' => ['_transaction_id' => $txn, '_amount' => 1, '_account_id' => $mine],
            'update_expense' => ['_expense_id' => $expense, '_date' => now()->toDateString(), '_category' => 'x', '_amount' => 1, '_account_id' => $mine],
            'void_expense' => ['_expense_id' => $expense, '_reason' => 'x'],
            'inv_adjust_stock' => ['_product_id' => $product, '_direction' => 'out', '_quantity' => 1, '_reason' => 'x'],
            'inv_set_opening_stock' => ['_product_id' => $product, '_quantity' => 3, '_unit_cost' => 1],
            'mark_item_damaged' => ['_stock_item_id' => $unit, '_reason' => 'x'],
            'cancel_purchase' => ['_purchase_id' => $purchase],
            'edit_purchase' => ['_purchase_id' => $purchase, '_payload' => ['items' => []]],
            'archive_customer' => ['_id' => $customer],
            'archive_supplier' => ['_id' => $supplier],
            'archive_product' => ['_id' => $product],
            'update_account_balance' => ['_account_id' => $account, '_delta' => 100],
            'update_customer_financials' => ['_id' => $customer, '_credit_limit' => 9, '_opening_balance' => 9],
            'update_supplier_financials' => ['_id' => $supplier, '_opening_balance' => 9],
            'update_purchase_metadata' => ['_purchase_id' => $purchase, '_reference_no' => 'x', '_notes' => 'x'],
            'hard_delete_account' => ['_account_id' => $account],
            'hard_delete_purchase' => ['_purchase_id' => $purchase],
            'hard_delete_stock_item' => ['_stock_item_id' => $unit],
            'create_installment_plan' => ['_sale_id' => $sale, '_count' => 2, '_start_date' => now()->toDateString()],
            'create_quick_purchase' => ['_payload' => ['shop_id' => $b, 'supplier_id' => $supplier, 'idempotency_key' => 'z', 'items' => [['product_id' => $product, 'quantity' => 1, 'unit_cost' => 1, 'identifiers' => ['Z1']]], 'payments' => []]],
            'update_quick_purchase' => ['_purchase_id' => $purchase, '_payload' => ['items' => [], 'payments' => []]],
            'pur_post_return' => ['_shop_id' => $b, '_supplier_id' => $supplier, '_items' => [['product_id' => $product, 'quantity' => 1]]],
            'complete_pos_sale' => ['_payload' => ['shop_id' => $b, 'invoice_no' => 'ATT-1', 'customer_id' => $customer, 'paid_amount' => 0,
                'items' => [['product_id' => $product, 'stock_item_id' => $unit, 'quantity' => 1, 'unit_price' => 1]], 'payments' => []]],
            'process_return_exchange' => ['_payload' => ['sale_id' => $sale, 'items' => [['sale_item_id' => $saleItem, 'quantity' => 1, 'return_price' => 1]], 'refund_amount' => 1, 'account_id' => $mine]],
            'warranty_create_claim' => ['_payload' => ['sale_id' => $sale, 'sale_item_id' => $saleItem, 'stock_item_id' => $unit, 'problem' => 'x']],
            'set_stock_expiry' => ['_shop_id' => $b, '_product_id' => $product, '_quantity' => 1, '_expiry_date' => '2030-01-01'],
            'atomic_batch' => ['_ops' => [['table' => 'products', 'action' => 'update', 'payload' => ['selling_price' => 2], 'filters' => [['col' => 'id', 'op' => 'eq', 'value' => $product]]]]],
            'repair_imei_integrity' => ['_dry_run' => false],
            'accounts_fresh_start' => ['_new_openings' => [['account_id' => $account, 'amount' => 0]]],
        ];

        $before = $this->snapshot($this->b);
        foreach (['shop admin' => [$this->adminA, []], 'owner inside A' => [$this->owner, ['X-Shop-Id' => $this->a->id]]] as $who => [$user, $headers]) {
            Sanctum::actingAs($user);
            foreach ($calls as $fn => $args) {
                $this->postJson("/api/db/rpc/$fn", ['args' => $args], $headers);
                $this->assertSame($before, $this->snapshot($this->b), "$who changed the other shop with $fn");
            }
            foreach (['products' => $product, 'accounts' => $account, 'customers' => $customer, 'sales' => $sale, 'transactions' => $txn, 'stock_items' => $unit] as $table => $id) {
                foreach (['update', 'delete'] as $action) {
                    $this->postJson('/api/db/query', ['table' => $table, 'action' => $action, 'payload' => ['shop_id' => $this->a->id],
                        'filters' => [['col' => 'id', 'op' => 'eq', 'value' => $id]]], $headers);
                    $this->assertSame($before, $this->snapshot($this->b), "$who changed the other shop by $action on $table");
                }
            }
        }
    }

    public function test_the_owner_acts_as_shop_admin_only_inside_the_opened_shop(): void
    {
        Sanctum::actingAs($this->owner);
        $product = $this->made[$this->a->id]['product'];
        $call = fn (array $headers) => $this->postJson('/api/db/rpc/archive_product', ['args' => ['_id' => $product]], $headers);

        $call([])->assertJsonPath('error.message', 'Not authorized');
        $call(['X-Shop-Id' => $this->a->id])->assertJsonPath('error', null);
        $this->assertSame('archived', DB::table('products')->where('id', $product)->value('status'));
    }

    public function test_everyday_work_still_succeeds_with_the_shop_header(): void
    {
        Sanctum::actingAs($this->adminA);
        $h = ['X-Shop-Id' => $this->a->id];
        $unit = DB::table('stock_items')->where('shop_id', $this->a->id)->where('status', 'in_stock')->first();
        $account = $this->made[$this->a->id]['account'];
        $customer = DB::table('customers')->where('shop_id', $this->a->id)->where('name', 'ALPHA Customer')->value('id');
        $run = fn (string $fn, array $args) => $this->postJson("/api/db/rpc/$fn", ['args' => $args], $h)->assertJsonPath('error', null)->json('data');

        $run('complete_pos_sale', ['_payload' => ['invoice_no' => 'H-1', 'customer_id' => $customer, 'paid_amount' => 100, 'customer_paid' => 100,
            'items' => [['product_id' => $unit->product_id, 'stock_item_id' => $unit->id, 'quantity' => 1, 'unit_price' => 1500]],
            'payments' => [['account_id' => $account, 'amount' => 100]]]]);
        $sale = DB::table('sales')->where('invoice_no', 'H-1')->value('id');
        $run('collect_sale_due', ['_sale_id' => $sale, '_amount' => 200, '_account_id' => $account]);
        $run('post_cash_transaction', ['p_kind' => 'cash_in', 'p_account_id' => $account, 'p_amount' => 50]);
        $run('cancel_sale', ['_sale_id' => $sale]);
        $this->assertSame('in_stock', DB::table('stock_items')->where('id', $unit->id)->value('status'));
    }

    public function test_every_action_is_recorded_with_who_did_it(): void
    {
        $h = ['X-Shop-Id' => $this->a->id];
        $account = $this->made[$this->a->id]['account'];
        $staff = User::create(['name' => 'Counter Boy', 'email' => 's@t.test', 'password' => Hash::make('secret123')]);
        UserShopRole::create(['user_id' => $staff->id, 'shop_id' => $this->a->id, 'role' => 'sales_staff', 'status' => 'active']);
        UserActiveShop::create(['user_id' => $staff->id, 'shop_id' => $this->a->id]);
        DB::table('activity_logs')->delete();

        $unit = DB::table('stock_items')->where('shop_id', $this->a->id)->where('status', 'in_stock')->first();
        $customer = DB::table('customers')->where('shop_id', $this->a->id)->where('name', 'ALPHA Customer')->value('id');
        $run = function (User $u, string $fn, array $args) use ($h) {
            Sanctum::actingAs($u);

            return $this->postJson("/api/db/rpc/$fn", ['args' => $args], $h)->assertJsonPath('error', null)->json('data');
        };

        $run($staff, 'complete_pos_sale', ['_payload' => ['invoice_no' => 'W-1', 'customer_id' => $customer, 'paid_amount' => 100, 'customer_paid' => 100,
            'items' => [['product_id' => $unit->product_id, 'stock_item_id' => $unit->id, 'quantity' => 1, 'unit_price' => 1500]],
            'payments' => [['account_id' => $account, 'amount' => 100]]]]);
        $sale = DB::table('sales')->where('invoice_no', 'W-1')->value('id');
        $run($this->adminA, 'collect_sale_due', ['_sale_id' => $sale, '_amount' => 200, '_account_id' => $account]);
        $run($this->adminA, 'post_cash_transaction', ['p_kind' => 'cash_out', 'p_account_id' => $account, 'p_amount' => 40, 'p_note' => 'tea']);
        $txn = DB::table('transactions')->where('shop_id', $this->a->id)->where('note', 'tea')->value('id');
        $run($this->adminA, 'void_cash_transaction', ['_transaction_id' => $txn, '_reason' => 'wrong entry']);
        $run($this->owner, 'post_expense', ['_date' => now()->toDateString(), '_category' => 'Rent', '_amount' => 75, '_account_id' => $account]);

        Sanctum::actingAs($this->adminA);
        $this->postJson('/api/db/query', ['table' => 'products', 'action' => 'update', 'payload' => ['selling_price' => 1600],
            'filters' => [['col' => 'id', 'op' => 'eq', 'value' => $this->made[$this->a->id]['product']]]], $h)->assertJsonPath('error', null);
        $this->postJson('/api/db/query', ['table' => 'customers', 'action' => 'insert', 'payload' => ['name' => 'New Buyer', 'phone' => '01911111111']], $h)->assertJsonPath('error', null);
        // A refused action leaves no line.
        $this->postJson('/api/db/rpc/post_expense', ['args' => ['_category' => 'x', '_amount' => -1]], $h);

        $list = $run($this->adminA, 'list_activity', ['_limit' => 50]);
        $lines = collect($list['rows'])->map(fn ($r) => $r['user_name'].' | '.$r['summary'].' | '.$r['amount'])->implode("\n");
        $this->assertSame(7, $list['total'], $lines);
        foreach (['Counter Boy | New sale · W-1 · ALPHA Customer | 1500', 'a@t.test | Collected due · W-1 · ALPHA Customer | 200',
            'a@t.test | Cash Out · ALPHA Cash · tea | 40', 'a@t.test | Voided cash entry', 'wrong entry',
            'o (Owner) | Added expense · Rent | 75', 'Edited product · ALPHA Phone · selling price 1500', '→ 1600', 'Added customer · New Buyer'] as $expected) {
            $this->assertStringContainsString($expected, $lines);
        }

        // Staff see their own lines; the other shop sees none of them.
        $this->assertSame(1, $run($staff, 'list_activity', [])['total']);
        Sanctum::actingAs($this->adminB);
        $this->assertSame(0, $this->postJson('/api/db/rpc/list_activity', ['args' => []])->json('data.total'));
        $this->assertStringContainsString('access', $this->postJson('/api/db/rpc/list_activity', ['args' => ['_shop_id' => $this->a->id]])->json('error.message'));
        // The owner sees every shop from the Organization panel.
        Sanctum::actingAs($this->owner);
        $this->assertSame(7, $this->postJson('/api/db/rpc/list_activity', ['args' => []])->json('data.total'));
        $this->assertSame(1, $this->postJson('/api/db/rpc/list_activity', ['args' => ['_user_id' => $staff->id]])->json('data.total'));
    }

    public function test_records_remember_their_creator_and_it_cannot_be_forged(): void
    {
        Sanctum::actingAs($this->adminA);
        $h = ['X-Shop-Id' => $this->a->id];
        foreach (['transactions', 'sales', 'expenses', 'purchases', 'stock_movements'] as $table) {
            $this->assertSame(0, DB::table($table)->where('shop_id', $this->a->id)->whereNull('created_by')->count(), "$table without creator");
        }
        $account = $this->made[$this->a->id]['account'];
        $this->postJson('/api/db/rpc/atomic_batch', ['args' => ['_ops' => [
            ['table' => 'transactions', 'action' => 'insert', 'payload' => ['account_id' => $account, 'amount' => 5, 'type' => 'debit', 'reference_type' => 'transfer_out', 'created_by' => $this->adminB->id]],
        ]]], $h)->assertJsonPath('error', null);
        $row = DB::table('transactions')->where('reference_type', 'transfer_out')->where('shop_id', $this->a->id)->first();
        $this->assertSame($this->adminA->id, $row->created_by);
        $this->assertStringContainsString('Transfer between accounts', DB::table('activity_logs')->orderByDesc('created_at')->where('category', 'account')->value('summary'));
    }
}
