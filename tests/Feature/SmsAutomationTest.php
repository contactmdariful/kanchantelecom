<?php

namespace Tests\Feature;

use App\Models\{Account, Customer, Due, GlobalRole, Purchase, SaleItem, Supplier, SupplierPayment, Sale, Shop, SmsAutomationRule, SmsLog, SmsSetting, SmsTemplate, User, UserActiveShop, UserShopRole};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SmsAutomationTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private function member(string $role, string $email): User
    {
        $this->shop ??= Shop::create(['code' => 's', 'name' => 'Test Shop', 'status' => 'active']);
        $user = User::create(['name' => $role, 'email' => $email, 'password' => Hash::make('secret-pass')]);
        UserShopRole::create(['user_id' => $user->id, 'shop_id' => $this->shop->id, 'role' => $role, 'status' => 'active']);
        UserActiveShop::create(['user_id' => $user->id, 'shop_id' => $this->shop->id]);

        return $user;
    }

    public function test_defaults_are_created_once_and_switched_off(): void
    {
        Sanctum::actingAs($this->member('shop_admin', 'a@t.test'));

        $this->postJson('/api/db/rpc/ensure_sms_defaults', ['args' => []])->assertOk();
        $this->postJson('/api/db/rpc/ensure_sms_defaults', ['args' => []])->assertOk();

        $this->assertSame(1, SmsSetting::withoutShopScope()->count());
        $this->assertSame(15, SmsTemplate::withoutShopScope()->where('language', 'bn')->count());
        $this->assertSame(8, SmsAutomationRule::withoutShopScope()->count());
        $this->assertFalse((bool) SmsSetting::withoutShopScope()->first()->is_enabled);
        // Only the two kinds that were already being sent start switched on.
        $this->assertSame(['ledger', 'supplier_payment'], SmsAutomationRule::withoutShopScope()->where('is_enabled', true)->orderBy('rule_type')->pluck('rule_type')->all());
    }

    public function test_run_now_sends_each_due_reminder_once_until_the_repeat_day(): void
    {
        Http::fake(['*' => Http::response(['response_code' => 202])]);
        Sanctum::actingAs($this->member('manager', 'm@t.test'));
        $this->postJson('/api/db/rpc/ensure_sms_defaults', ['args' => []])->assertOk();

        $customer = Customer::create(['shop_id' => $this->shop->id, 'name' => 'Rahim', 'phone' => '01711111111']);
        $sale = Sale::create(['shop_id' => $this->shop->id, 'customer_id' => $customer->id, 'invoice_no' => 'INV-1', 'subtotal' => 500, 'total_amount' => 500, 'paid_amount' => 100, 'due_amount' => 400, 'payment_method' => 'due', 'status' => 'confirmed']);
        $due = Due::create(['shop_id' => $this->shop->id, 'sale_id' => $sale->id, 'customer_id' => $customer->id, 'total_amount' => 500, 'paid_amount' => 100, 'remaining_amount' => 400, 'status' => 'partial']);
        $second = Sale::create(['shop_id' => $this->shop->id, 'customer_id' => $customer->id, 'invoice_no' => 'INV-2', 'subtotal' => 100, 'total_amount' => 100, 'paid_amount' => 0, 'due_amount' => 100, 'payment_method' => 'due', 'status' => 'confirmed']);
        $other = Due::create(['shop_id' => $this->shop->id, 'sale_id' => $second->id, 'customer_id' => $customer->id, 'total_amount' => 100, 'paid_amount' => 0, 'remaining_amount' => 100, 'status' => 'pending']);
        DB::table('dues')->whereIn('id', [$due->id, $other->id])->update(['created_at' => now()->subDays(10)]);

        $run = fn () => $this->postJson('/api/functions/sms-reminder-cron', [])->assertOk()->json();

        $this->assertTrue($run()['skipped'] ?? false, 'nothing is sent while SMS is off');

        SmsSetting::withoutShopScope()->update(['is_enabled' => true, 'api_key' => 'k', 'sender_id' => 's']);
        SmsAutomationRule::withoutShopScope()->where('rule_type', 'due_reminder')->update(['is_enabled' => true]);

        $this->assertSame(1, $run()['due']['sent'] ?? null);
        // Both invoices in one message, in Bangla, sent as unicode.
        $this->assertStringContainsString('বকেয়া 500৳', SmsLog::withoutShopScope()->where('status', 'sent')->value('message_body'));
        Http::assertSent(fn ($r) => $r['type'] === 'unicode' && str_contains($r['message'], 'Test Shop'));
        $this->assertSame(0, $run()['due']['processed'], 'no second message the same day');

        DB::table('sms_logs')->update(['created_at' => now()->subDays(8)]);
        $this->assertSame(1, $run()['due']['sent'], 'repeats after repeat_days');
    }

    public function test_salesman_cannot_read_the_gateway_key_or_run_reminders(): void
    {
        Sanctum::actingAs($this->member('shop_admin', 'a@t.test'));
        $this->postJson('/api/db/rpc/ensure_sms_defaults', ['args' => []])->assertOk();
        Sanctum::actingAs($this->member('sales_staff', 'x@t.test'));

        $rows = $this->postJson('/api/db/query', ['table' => 'sms_settings', 'action' => 'select'])->json('data');
        $this->assertEmpty($rows);
        $this->postJson('/api/functions/sms-reminder-cron', [])->assertStatus(401);
        $this->assertNotNull($this->postJson('/api/db/rpc/ensure_sms_defaults', ['args' => []])->json('error'));
    }

    /** A shop with SMS on, stock to sell and a customer. */
    private function selling(): array
    {
        Http::fake(['*' => Http::response(['response_code' => 202])]);
        Sanctum::actingAs($this->member('shop_admin', 'a@t.test'));
        $this->rpc('ensure_sms_defaults', []);
        SmsSetting::withoutShopScope()->update(['is_enabled' => true, 'api_key' => 'k', 'sender_id' => 's']);

        $cash = Account::create(['shop_id' => $this->shop->id, 'name' => 'Cash', 'account_type' => 'cash', 'opening_balance' => 100000, 'current_balance' => 100000]);
        $customer = Customer::create(['shop_id' => $this->shop->id, 'name' => 'Rahim', 'phone' => '01711111111']);
        $product = $this->row('products', ['name' => 'Cover', 'selling_price' => 1500, 'purchase_price' => 1000, 'cost_price' => 1000, 'track_type' => 'imei', 'product_type' => 'mobile']);
        $stock = fn () => $this->row('stock_items', ['product_id' => $product['id'], 'imei1' => uniqid(), 'barcode' => uniqid(), 'cost_price' => 1000, 'status' => 'in_stock'])['id'];
        $sell = function (float $paid) use ($customer, $product, $stock, $cash) {
            $unit = $stock();
            $id = $this->rpc('complete_pos_sale', ['_payload' => ['invoice_no' => 'T'.uniqid(), 'customer_id' => $customer->id, 'paid_amount' => $paid, 'customer_paid' => $paid,
                'items' => [['product_id' => $product['id'], 'stock_item_id' => $unit, 'quantity' => 1, 'unit_price' => 1500]],
                'payments' => $paid > 0 ? [['account_id' => $cash->id, 'amount' => $paid]] : []]])['sale_id'];

            return [Sale::find($id), $unit];
        };

        return [$cash, $customer, $sell];
    }

    private function rpc(string $fn, array $args): mixed
    {
        $r = $this->postJson('/api/db/rpc/'.$fn, ['args' => $args]);
        $this->assertNull($r->json('error'), $fn.': '.$r->getContent());

        return $r->json('data');
    }

    private function row(string $table, array $payload): array
    {
        $r = $this->postJson('/api/db/query', ['table' => $table, 'action' => 'insert', 'select' => '*', 'single' => true, 'payload' => $payload]);
        $this->assertNull($r->json('error'), $r->getContent());

        return $r->json('data');
    }

    private function sent(string $type): array
    {
        return SmsLog::withoutShopScope()->where('message_type', $type)->where('status', 'sent')->orderBy('created_at')->pluck('message_body')->all();
    }

    private function switchOn(string ...$events): void
    {
        SmsAutomationRule::withoutShopScope()->whereIn('rule_type', $events)->update(['is_enabled' => true]);
    }

    public function test_sales_returns_cancels_and_collections_send_their_own_bangla_sms(): void
    {
        [$cash, $customer, $sell] = $this->selling();

        $sell(500);
        Http::assertNothingSent();

        $this->switchOn('sale_confirmation', 'sale_return', 'sale_cancelled', 'payment_received');
        [$sale, $unit] = $sell(500);
        $this->assertStringContainsString('মোট 1,500৳, জমা 500৳, বাকি 1,000৳', $this->sent('sale_confirmation')[0]);

        $this->rpc('collect_sale_due', ['_sale_id' => $sale->id, '_amount' => 200, '_account_id' => $cash->id, '_note' => null]);
        // 800 left on this invoice and 1,000 on the first.
        $this->assertStringContainsString('200৳ পেয়েছি। মোট বকেয়া 1,800৳', $this->sent('payment_received')[0]);
        $this->rpc('collect_customer_bulk_due', ['_customer_id' => $customer->id, '_amount' => 300, '_account_id' => $cash->id]);
        $this->assertStringContainsString('300৳ পেয়েছি', $this->sent('payment_received')[1]);

        $item = SaleItem::where('sale_id', $sale->id)->first();
        $sale->refresh();
        $this->rpc('process_return_exchange', ['_payload' => ['sale_id' => $sale->id,
            'return_items' => [['sale_item_id' => $item->id, 'stock_item_id' => $unit, 'quantity' => 1, 'unit_price' => 1500, 'return_price' => 1500, 'condition' => 'good']],
            'payments' => [['account_id' => $cash->id, 'amount' => -((float) $sale->paid_amount)]]]]);
        $this->assertStringContainsString('পণ্য ফেরত 1,500৳', $this->sent('sale_return')[0] ?? '');

        [$other] = $sell(0);
        $this->rpc('cancel_sale', ['_sale_id' => $other->id]);
        $this->assertStringContainsString('বাতিল হয়েছে', $this->sent('sale_cancelled')[0] ?? '');

        foreach (SmsLog::withoutShopScope()->pluck('message_body') as $body) {
            $this->assertStringNotContainsString('{', $body);
        }
    }

    public function test_hawlat_and_supplier_messages_use_the_saved_amounts(): void
    {
        [$cash] = $this->selling();
        $person = $this->row('personal_ledger_people', ['name' => 'Karim', 'phone' => '01811111111']);
        $tx = $this->rpc('create_personal_ledger_transaction', ['p_person_id' => $person['id'], 'p_transaction_type' => 'hawlat_given', 'p_amount' => 4000, 'p_account_id' => $cash->id]);
        $ask = fn () => $this->postJson('/api/functions/send-sms', ['template_type' => 'ledger', 'related_id' => $tx['ledger_transaction_id']])->json();

        $this->assertSame('sent', $ask()['status'] ?? null);
        $this->assertStringContainsString('হাওলাত নিলেন 4,000৳। হাওলাত বাকি 4,000৳', $this->sent('personal_ledger')[0]);
        $this->assertSame('duplicate', $ask()['status'] ?? null);

        $reminder = $this->rpc('sms_compose', ['_kind' => 'ledger_due', '_id' => $person['id']]);
        $this->assertStringContainsString('হাওলাত 4,000৳ বাকি', $reminder['message']);

        SmsAutomationRule::withoutShopScope()->where('rule_type', 'ledger')->update(['is_enabled' => false]);
        $this->assertSame('rule_disabled', $ask()['reason'] ?? null);

        $supplier = Supplier::create(['shop_id' => $this->shop->id, 'name' => 'Dealer', 'phone' => '01911111111']);
        $purchase = Purchase::create(['shop_id' => $this->shop->id, 'supplier_id' => $supplier->id, 'invoice_no' => 'P-1', 'subtotal' => 5000, 'total_amount' => 5000, 'paid_amount' => 1200, 'due_amount' => 3800, 'status' => 'confirmed']);
        $payment = SupplierPayment::create(['shop_id' => $this->shop->id, 'supplier_id' => $supplier->id, 'purchase_id' => $purchase->id, 'account_id' => $cash->id, 'amount' => 1200, 'date' => today()]);
        $this->postJson('/api/functions/send-sms', ['template_type' => 'supplier_payment', 'related_id' => $payment->id, 'recipient_phone' => '01911111111'])->assertOk();
        $this->assertStringContainsString('আপনাকে 1,200৳ পরিশোধ করা হলো। বর্তমান বাকি 3,800৳', $this->sent('supplier_payment')[0]);
    }

    public function test_a_reminder_is_only_written_when_something_is_due(): void
    {
        [, $customer, $sell] = $this->selling();
        $refused = $this->postJson('/api/db/rpc/sms_compose', ['args' => ['_kind' => 'customer_due', '_id' => $customer->id]]);
        $this->assertStringContainsString('Nothing is due', $refused->json('error.message'));

        $sell(500);
        $reminder = $this->rpc('sms_compose', ['_kind' => 'customer_due', '_id' => $customer->id]);
        $this->assertSame('01711111111', $reminder['phone']);
        $this->assertStringContainsString('আপনার বকেয়া 1,000৳', $reminder['message']);
    }

    public function test_only_the_owner_decides_which_messages_go_out(): void
    {
        $this->selling();
        $admin = User::where('email', 'a@t.test')->first();

        $direct = $this->postJson('/api/db/query', ['table' => 'sms_automation_rules', 'action' => 'update', 'payload' => ['is_enabled' => true], 'filters' => [['col' => 'rule_type', 'op' => 'eq', 'val' => 'sale_confirmation']]]);
        $this->assertNotNull($direct->json('error'), $direct->getContent());
        $asAdmin = $this->postJson('/api/db/rpc/org_set_shop_sms_event', ['args' => ['_shop' => $this->shop->id, '_event' => 'sale_confirmation', '_on' => true]]);
        $this->assertNotNull($asAdmin->json('error'));

        $owner = User::create(['name' => 'owner', 'email' => 'o@t.test', 'password' => Hash::make('secret-pass')]);
        GlobalRole::create(['user_id' => $owner->id, 'role' => 'super_admin']);
        Sanctum::actingAs($owner);
        $this->rpc('org_set_shop_sms_event', ['_shop' => $this->shop->id, '_event' => 'sale_confirmation', '_on' => true]);
        $shop = collect($this->rpc('org_get_integrations', [])['shops'])->firstWhere('id', $this->shop->id);
        $this->assertTrue($shop['events']['sale_confirmation']);
        $this->assertFalse($shop['events']['sale_return']);

        // An old screen still asking for a sale message does not send a second one.
        Sanctum::actingAs($admin);
        $old = $this->postJson('/api/functions/send-sms', ['recipient_phone' => '01711111111', 'template_type' => 'sale_confirmation'])->json();
        $this->assertSame('sent_by_server', $old['reason'] ?? null);
    }

    public function test_old_english_defaults_become_bangla_and_edited_messages_stay(): void
    {
        Sanctum::actingAs($this->member('shop_admin', 'a@t.test'));
        $this->rpc('ensure_sms_defaults', []);
        DB::table('sms_templates')->where('template_type', 'due_reminder')->update(['language' => 'en', 'body' => 'Dear {customer_name}, your due amount is {due_amount} taka. Please pay soon. Invoice: {invoice_no}. - Test Shop']);
        DB::table('sms_templates')->where('template_type', 'payment_received')->update(['language' => 'en', 'body' => 'My own words {paid_amount}']);

        (require database_path('migrations/2026_12_28_500000_bangla_sms_templates_and_events.php'))->up();

        $this->assertStringContainsString('আপনার বকেয়া', DB::table('sms_templates')->where('template_type', 'due_reminder')->value('body'));
        $this->assertSame('My own words {paid_amount}', DB::table('sms_templates')->where('template_type', 'payment_received')->value('body'));
        $this->assertSame(15, DB::table('sms_templates')->count());
    }

    public function test_export_history_gets_the_current_user(): void
    {
        $user = $this->member('shop_admin', 'a@t.test');
        Sanctum::actingAs($user);

        $res = $this->postJson('/api/db/query', ['table' => 'export_history', 'action' => 'insert', 'payload' => [
            'export_type' => 'balance_audit', 'format' => 'csv', 'filename' => 'a.csv', 'row_count' => 1, 'metadata' => ['matches' => 1],
        ]]);

        $this->assertNull($res->json('error'), $res->getContent());
        $this->assertSame($user->id, DB::table('export_history')->value('user_id'));
    }
}
