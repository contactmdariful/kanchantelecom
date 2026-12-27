<?php

namespace Tests\Feature;

use App\Models\{Account, Customer, DailyClosing, Due, DueCollection, Expense, PersonalLedgerPerson, Product, Purchase, Sale, Shop, StockItem, Supplier, Transaction, User, UserActiveShop, UserShopRole};
use App\Services\Db\QueryExecutor;
use App\Services\Db\RpcDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Money and stock stay correct through the write actions not covered by BusinessCycleTest. */
class WriteFlowsTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;
    private User $admin;
    private Account $cash;
    private Account $bank;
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
        $this->cash = Account::create(['name' => 'Cash', 'account_type' => 'cash', 'status' => 'active', 'opening_balance' => 10000, 'current_balance' => 10000]);
        $this->bank = Account::create(['name' => 'Bank', 'account_type' => 'bank', 'status' => 'active', 'opening_balance' => 0, 'current_balance' => 0]);
        $this->customer = Customer::create(['name' => 'Rahim', 'phone' => '01700000000']);
        $this->supplier = Supplier::create(['name' => 'Dealer', 'phone' => '01800000000']);
    }

    private function rpc(string $fn, array $args, bool $expectError = false): mixed
    {
        $r = app(RpcDispatcher::class)->dispatch($fn, $args, $this->admin->id);
        if ($expectError) {
            $this->assertNotNull($r['error'], $fn.' should have been refused');

            return $r['error'];
        }
        $this->assertNull($r['error'], $fn.': '.json_encode($r['error']));

        return $r['data'];
    }

    private function insert(string $table, array $payload): array
    {
        $r = app(QueryExecutor::class)->run(['table' => $table, 'action' => 'insert', 'select' => '*', 'single' => true, 'payload' => $payload]);
        $this->assertNull($r['error'], $table.': '.json_encode($r['error']));

        return $r['data'];
    }

    /** [cash balance, bank balance] */
    private function balances(): array
    {
        return [(float) $this->cash->fresh()->current_balance, (float) $this->bank->fresh()->current_balance];
    }

    private function product(): array
    {
        return $this->insert('products', ['name' => 'P '.uniqid(), 'selling_price' => 1500, 'purchase_price' => 1000, 'cost_price' => 1000, 'track_type' => 'imei', 'product_type' => 'mobile']);
    }

    private function sell(float $paid): Sale
    {
        $p = $this->product();
        $unit = $this->insert('stock_items', ['product_id' => $p['id'], 'imei1' => uniqid(), 'barcode' => uniqid(), 'cost_price' => 1000, 'status' => 'in_stock']);
        $r = $this->rpc('complete_pos_sale', ['_payload' => [
            'invoice_no' => 'T'.uniqid(), 'customer_id' => $this->customer->id, 'paid_amount' => $paid, 'customer_paid' => $paid,
            'items' => [['product_id' => $p['id'], 'stock_item_id' => $unit['id'], 'quantity' => 1, 'unit_price' => 1500]],
            'payments' => $paid > 0 ? [['account_id' => $this->cash->id, 'amount' => $paid]] : [],
        ]]);

        return Sale::find($r['sale_id']);
    }

    private function openDue(): float
    {
        return (float) Due::where('customer_id', $this->customer->id)->whereIn('status', ['pending', 'partial'])->sum('remaining_amount');
    }

    public function test_editing_a_sale_moves_money_and_due_together(): void
    {
        $sale = $this->sell(1000);
        $this->assertSame([11000.0, 0.0], $this->balances());

        $this->rpc('edit_sale_financial', ['_sale_id' => $sale->id, '_customer_id' => $this->customer->id, '_discount_amount' => 200,
            '_paid_amount' => 800, '_sale_type' => 'due', '_payment_account_id' => $this->cash->id, '_notes' => null, '_edit_reason' => 'wrong price']);

        $sale->refresh();
        $this->assertSame([1300.0, 800.0, 500.0], [(float) $sale->total_amount, (float) $sale->paid_amount, (float) $sale->due_amount]);
        $this->assertSame([10800.0, 0.0], $this->balances());
        $this->assertSame(500.0, $this->openDue());
    }

    public function test_bulk_due_collection_and_moving_payments_between_accounts(): void
    {
        $a = $this->sell(500);
        $this->sell(0);
        $this->assertSame(2500.0, $this->openDue());

        $this->rpc('collect_customer_bulk_due', ['_customer_id' => $this->customer->id, '_amount' => 1200, '_account_id' => $this->cash->id, '_note' => null]);
        $this->assertSame(1300.0, $this->openDue());
        $this->assertSame([11700.0, 0.0], $this->balances());
        $this->assertSame(0.0, (float) $a->fresh()->due_amount, 'oldest due is settled first');

        $collection = DueCollection::orderBy('created_at')->first();
        $this->rpc('change_due_collection_account', ['_collection_id' => $collection->id, '_new_account_id' => $this->bank->id, '_reason' => 'went to bank']);
        $this->assertSame(11700.0, array_sum($this->balances()));
        $this->assertSame((float) $collection->amount, $this->balances()[1]);

        $tx = Transaction::where('reference_type', 'sale')->where('account_id', $this->cash->id)->first();
        $this->assertNotNull($tx, 'sale payment entry');
        $before = $this->balances();
        $this->rpc('change_sale_payment_account', ['_transaction_id' => $tx->id, '_new_account_id' => $this->bank->id, '_reason' => 'x']);
        $this->assertSame([$before[0] - 500, $before[1] + 500], $this->balances());

        $this->rpc('collect_customer_bulk_due', ['_customer_id' => $this->customer->id, '_amount' => 5000, '_account_id' => $this->cash->id, '_note' => null]);
        $this->assertSame(0.0, $this->openDue(), 'never collects more than is owed');
        $this->assertSame(13000.0, array_sum($this->balances()));
    }

    public function test_expense_add_edit_void(): void
    {
        $r = $this->rpc('post_expense', ['_category' => 'Rent', '_amount' => 700, '_date' => now()->toDateString(), '_account_id' => $this->cash->id, '_note' => null]);
        $expense = Expense::first();
        $this->assertSame([9300.0, 0.0], $this->balances());

        $this->rpc('update_expense', ['_expense_id' => $expense->id, '_category' => 'Rent', '_amount' => 400, '_date' => now()->toDateString(), '_account_id' => $this->cash->id, '_note' => 'fixed']);
        $this->assertSame([9600.0, 0.0], $this->balances());

        $this->rpc('void_expense', ['_expense_id' => $expense->id, '_reason' => 'entered twice']);
        $this->assertSame([10000.0, 0.0], $this->balances());
        $this->rpc('void_expense', ['_expense_id' => $expense->id, '_reason' => 'again'], expectError: true);
        $this->assertSame([10000.0, 0.0], $this->balances());
    }

    public function test_cash_transfer_edit_void(): void
    {
        $this->rpc('post_cash_transaction', ['p_kind' => 'cash_out', 'p_account_id' => $this->cash->id, 'p_amount' => 3000, 'p_counter_account_id' => $this->bank->id]);
        $this->assertSame([7000.0, 3000.0], $this->balances());

        $tx = Transaction::where('account_id', $this->cash->id)->first();
        $this->rpc('edit_cash_transaction', ['p_transaction_id' => $tx->id, 'p_amount' => 1000, 'p_account_id' => $this->cash->id, 'p_counter_account_id' => $this->bank->id]);
        $this->assertSame([9000.0, 1000.0], $this->balances());

        $live = Transaction::where('account_id', $this->cash->id)->get()->first(fn ($t) => ! $t->voided_at);
        $this->rpc('void_cash_transaction', ['p_transaction_id' => $live->id, 'p_reason' => 'mistake']);
        $this->assertSame([10000.0, 0.0], $this->balances());

        $this->rpc('post_cash_transaction', ['p_kind' => 'cash_out', 'p_account_id' => $this->cash->id, 'p_amount' => 999999, 'p_counter_account_id' => $this->bank->id], expectError: true);
        $this->assertSame([10000.0, 0.0], $this->balances());
    }

    public function test_amanat_hawlat_add_edit_void(): void
    {
        $person = $this->insert('personal_ledger_people', ['name' => 'Karim', 'phone' => '01900000000']);
        $base = ['p_person_id' => $person['id'], 'p_account_id' => $this->cash->id, 'p_date' => now()->toDateString()];
        $balance = fn () => (float) PersonalLedgerPerson::find($person['id'])->current_balance;

        $this->rpc('create_personal_ledger_transaction', $base + ['p_transaction_type' => 'deposit', 'p_amount' => 5000]);
        $this->assertSame([15000.0, 0.0], $this->balances());
        $after = $balance();
        $this->assertSame(5000.0, abs($after));

        $tx = \App\Models\PersonalLedgerTransaction::first();
        $this->rpc('edit_personal_ledger_transaction', $base + ['p_transaction_id' => $tx->id, 'p_transaction_type' => 'deposit', 'p_amount' => 2000]);
        $this->assertSame([12000.0, 0.0], $this->balances());
        $this->assertSame(2000.0, abs($balance()));

        $live = \App\Models\PersonalLedgerTransaction::where('status', 'active')->first();
        $this->rpc('void_personal_ledger_transaction', ['p_transaction_id' => $live->id, 'p_reason' => 'wrong person', 'p_voided_by' => $this->admin->id]);
        $this->assertSame([10000.0, 0.0], $this->balances());
        $this->assertSame(0.0, $balance());
    }

    public function test_quick_purchase_with_part_payment_then_cancel(): void
    {
        $p = $this->insert('products', ['name' => 'Cable', 'selling_price' => 200, 'purchase_price' => 100, 'cost_price' => 100]);
        $payload = ['shop_id' => $this->shop->id, 'supplier_id' => $this->supplier->id, 'idempotency_key' => 'k1',
            'items' => [['product_id' => $p['id'], 'quantity' => 10, 'unit_cost' => 100]],
            'payments' => [['account_id' => $this->cash->id, 'amount' => 400]]];

        $id = $this->rpc('create_quick_purchase', ['_payload' => $payload]);
        $this->assertSame($id, $this->rpc('create_quick_purchase', ['_payload' => $payload]), 'double click does not buy twice');
        $this->assertSame(1, Purchase::count());
        $this->assertSame([9600.0, 0.0], $this->balances());
        $units = fn () => StockItem::where('product_id', $p['id'])->where('status', 'in_stock')->count();
        $this->assertSame(10, $units());
        $this->assertSame(600.0, (float) Purchase::find($id)->due_amount);

        $row = collect($this->rpc('pur_supplier_purchases', ['_shop_id' => $this->shop->id]))->firstWhere('supplier_id', $this->supplier->id);
        $this->assertSame(1000.0, (float) $row['purchase_total']);
        $this->assertSame(400.0, (float) $row['paid_amount']);
        $this->assertSame(600.0 + (float) $this->supplier->opening_balance, (float) $row['outstanding_amount']);

        $this->rpc('cancel_purchase', ['_purchase_id' => $id]);
        $this->assertSame([10000.0, 0.0], $this->balances());
        $this->assertSame(0, $units());
    }

    public function test_locked_day_and_unlock(): void
    {
        $day = ['_date' => now()->toDateString(), '_account_id' => $this->cash->id, '_opening_balance' => 10000, '_inflow' => 0, '_outflow' => 0, '_closing_balance' => 10000];
        $this->rpc('lock_daily_closing', $day);
        $this->rpc('lock_daily_closing', $day, expectError: true);
        $this->assertSame(1, DailyClosing::count());
        $this->rpc('unlock_daily_closing', ['_id' => DailyClosing::first()->id]);
        $this->assertSame(0, DailyClosing::count());
    }

    public function test_archive_restore_and_fresh_start(): void
    {
        $p = $this->product();
        foreach ([['product', $p['id'], Product::class], ['customer', $this->customer->id, Customer::class], ['supplier', $this->supplier->id, Supplier::class]] as [$kind, $id, $class]) {
            $this->rpc('archive_'.$kind, ['_id' => $id]);
            $this->rpc('restore_'.$kind, ['_id' => $id]);
            $this->assertNotNull($class::find($id), $kind.' is back');
        }

        $this->rpc('post_cash_transaction', ['p_kind' => 'cash_out', 'p_account_id' => $this->cash->id, 'p_amount' => 100]);
        $this->sell(500);
        $this->rpc('accounts_fresh_start', ['_new_openings' => [$this->cash->id => 2000]]);
        $this->assertSame([2500.0, 0.0], $this->balances(), 'sale entries are kept, manual ones cleared');
    }

    public function test_installment_plan_follows_the_invoice_due(): void
    {
        $sale = $this->sell(500);
        $this->rpc('create_installment_plan', ['_sale_id' => $sale->id, '_count' => 0], expectError: true);
        $id = $this->rpc('create_installment_plan', ['_sale_id' => $sale->id, '_count' => 3, '_start_date' => '2026-01-31']);
        $this->rpc('create_installment_plan', ['_sale_id' => $sale->id, '_count' => 2], expectError: true);

        $plan = function () {
            $r = app(QueryExecutor::class)->run(['table' => 'installments', 'action' => 'select', 'select' => '*', 'single' => true]);

            return [(float) $r['data']['remaining_amount'], $r['data']['status']];
        };
        $this->assertSame([1000.0, 'active'], $plan());
        $row = \App\Models\Installment::find($id);
        $this->assertSame([334.0, '2026-04-30'], [(float) $row->monthly_amount, $row->end_date->toDateString()]);

        // An instalment is an ordinary due collection, so the debt is recorded once.
        $this->rpc('collect_sale_due', ['_sale_id' => $sale->id, '_amount' => 334, '_account_id' => $this->cash->id]);
        $this->assertSame([666.0, 'active'], $plan());
        $this->assertSame(666.0, $this->openDue());

        $this->rpc('reverse_due_collection', ['_collection_id' => DueCollection::first()->id, '_reason' => 'x']);
        $this->assertSame([1000.0, 'active'], $plan());

        $this->rpc('cancel_sale', ['_sale_id' => $sale->id]);
        $this->assertSame([0.0, 'cancelled'], $plan());
    }

    public function test_browser_timestamps_can_be_saved(): void
    {
        config(['app.timezone' => 'Asia/Dhaka']);
        \App\Models\Profile::create(['user_id' => $this->admin->id, 'full_name' => 'A', 'status' => 'active']);

        $r = app(QueryExecutor::class)->run(['table' => 'profiles', 'action' => 'update',
            'filters' => [['col' => 'user_id', 'op' => 'eq', 'value' => $this->admin->id]],
            'payload' => ['full_name' => 'B', 'updated_at' => '2026-12-27T21:37:25.125Z']]);

        $this->assertNull($r['error'], json_encode($r['error']));
        $this->assertDatabaseHas('profiles', ['full_name' => 'B', 'updated_at' => '2026-12-28 03:37:25']);
    }

    public function test_adjust_and_opening_stock_change_sellable_units(): void
    {
        $p = $this->insert('products', ['name' => 'Cover', 'selling_price' => 200, 'purchase_price' => 100, 'cost_price' => 100, 'track_type' => 'quantity']);
        $units = fn () => StockItem::where('product_id', $p['id'])->where('status', 'in_stock')->count();
        $args = fn (string $dir, int $q) => ['_shop_id' => $this->shop->id, '_product_id' => $p['id'], '_direction' => $dir, '_reason' => 'correction', '_quantity' => $q];

        $this->rpc('inv_set_opening_stock', ['_shop_id' => $this->shop->id, '_product_id' => $p['id'], '_quantity' => 3, '_unit_cost' => 90]);
        $this->assertSame(3, $units());
        $this->rpc('inv_adjust_stock', $args('increase', 2));
        $this->assertSame(5, $units());
        $this->rpc('inv_adjust_stock', $args('decrease', 4));
        $this->assertSame(1, $units());
        $this->rpc('inv_adjust_stock', $args('decrease', 2), expectError: true);
        $this->assertSame(1, $units(), 'a failed adjustment changes nothing');

        $phone = $this->insert('products', ['name' => 'Phone', 'selling_price' => 9000, 'purchase_price' => 8000, 'track_type' => 'imei']);
        $this->rpc('inv_adjust_stock', ['_product_id' => $phone['id']] + $args('increase', 1), expectError: true);
        $this->assertSame(0, StockItem::where('product_id', $phone['id'])->count());
    }
}
