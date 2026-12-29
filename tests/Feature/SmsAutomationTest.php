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
        $this->assertSame(25, SmsTemplate::withoutShopScope()->where('language', 'bn')->count());
        $this->assertSame(12, SmsAutomationRule::withoutShopScope()->count());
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
        $this->assertStringContainsString('500 টাকা বকেয়া', SmsLog::withoutShopScope()->where('status', 'sent')->value('message_body'));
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
        $this->assertStringContainsString('1,500 টাকার পণ্য কিনেছেন। দিয়েছেন 500 টাকা, বাকি 1,000 টাকা', $this->sent('sale_confirmation')[0]);

        $this->rpc('collect_sale_due', ['_sale_id' => $sale->id, '_amount' => 200, '_account_id' => $cash->id, '_note' => null]);
        // 800 left on this invoice and 1,000 on the first.
        $this->assertStringContainsString('200 টাকা পেয়েছে। মোট বকেয়া 1,800 টাকা', $this->sent('payment_received')[0]);
        $this->rpc('collect_customer_bulk_due', ['_customer_id' => $customer->id, '_amount' => 300, '_account_id' => $cash->id]);
        $this->assertStringContainsString('300 টাকা পেয়েছে', $this->sent('payment_received')[1]);

        $item = SaleItem::where('sale_id', $sale->id)->first();
        $sale->refresh();
        $this->rpc('process_return_exchange', ['_payload' => ['sale_id' => $sale->id,
            'return_items' => [['sale_item_id' => $item->id, 'stock_item_id' => $unit, 'quantity' => 1, 'unit_price' => 1500, 'return_price' => 1500, 'condition' => 'good']],
            'payments' => [['account_id' => $cash->id, 'amount' => -((float) $sale->paid_amount)]]]]);
        $this->assertStringContainsString('1,500 টাকার পণ্য ফেরত', $this->sent('sale_return')[0] ?? '');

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
        $this->assertStringContainsString('4,000 টাকা হাওলাত নিলেন। এখন আপনার কাছে পাওনা 4,000 টাকা', $this->sent('personal_ledger')[0]);
        $this->assertSame('duplicate', $ask()['status'] ?? null);

        $reminder = $this->rpc('sms_compose', ['_kind' => 'ledger_due', '_id' => $person['id']]);
        $this->assertStringContainsString('হাওলাতের 4,000 টাকা পাওনা', $reminder['message']);

        SmsAutomationRule::withoutShopScope()->where('rule_type', 'ledger')->update(['is_enabled' => false]);
        $this->assertSame('rule_disabled', $ask()['reason'] ?? null);

        $supplier = Supplier::create(['shop_id' => $this->shop->id, 'name' => 'Dealer', 'phone' => '01911111111']);
        $purchase = Purchase::create(['shop_id' => $this->shop->id, 'supplier_id' => $supplier->id, 'invoice_no' => 'P-1', 'subtotal' => 5000, 'total_amount' => 5000, 'paid_amount' => 1200, 'due_amount' => 3800, 'status' => 'confirmed']);
        $payment = SupplierPayment::create(['shop_id' => $this->shop->id, 'supplier_id' => $supplier->id, 'purchase_id' => $purchase->id, 'account_id' => $cash->id, 'amount' => 1200, 'date' => today()]);
        $this->postJson('/api/functions/send-sms', ['template_type' => 'supplier_payment', 'related_id' => $payment->id, 'recipient_phone' => '01911111111'])->assertOk();
        $this->assertStringContainsString('আপনাকে 1,200 টাকা পরিশোধ করেছে। এখন আপনার পাওনা 3,800 টাকা', $this->sent('supplier_payment')[0]);
    }

    public function test_a_reminder_is_only_written_when_something_is_due(): void
    {
        [, $customer, $sell] = $this->selling();
        $refused = $this->postJson('/api/db/rpc/sms_compose', ['args' => ['_kind' => 'customer_due', '_id' => $customer->id]]);
        $this->assertStringContainsString('Nothing is due', $refused->json('error.message'));

        $sell(500);
        $reminder = $this->rpc('sms_compose', ['_kind' => 'customer_due', '_id' => $customer->id]);
        $this->assertSame('01711111111', $reminder['phone']);
        $this->assertStringContainsString('আপনার 1,000 টাকা বকেয়া', $reminder['message']);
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

        $this->assertStringContainsString('বকেয়া', DB::table('sms_templates')->where('template_type', 'due_reminder')->value('body'));
        $this->assertSame('My own words {paid_amount}', DB::table('sms_templates')->where('template_type', 'payment_received')->value('body'));
        $this->assertSame(25, DB::table('sms_templates')->count());
    }

    private function owner(): User
    {
        $owner = User::create(['name' => 'owner', 'email' => 'o'.uniqid().'@t.test', 'password' => Hash::make('secret-pass')]);
        GlobalRole::create(['user_id' => $owner->id, 'role' => 'super_admin']);
        Sanctum::actingAs($owner);

        return $owner;
    }

    public function test_one_tap_sends_the_whole_balance_once(): void
    {
        [$cash, $customer, $sell] = $this->selling();
        $nothing = $this->postJson('/api/db/rpc/sms_send_now', ['args' => ['_kind' => 'customer_due', '_id' => $customer->id]]);
        $this->assertStringContainsString('Nothing is due', $nothing->json('error.message'));

        $sell(500);
        [$sale] = $sell(0);
        $due = Due::withoutShopScope()->where('sale_id', $sale->id)->firstOrFail();

        // From one invoice's row the customer still hears the total.
        $sent = $this->rpc('sms_send_now', ['_kind' => 'due', '_id' => $due->id]);
        $this->assertSame('sent', $sent['status']);
        $this->assertSame('প্রিয় Rahim, Test Shop-এ আপনার 2,500 টাকা বকেয়া আছে। অনুগ্রহ করে টাকাটি পরিশোধ করুন।', $sent['message']);
        $again = $this->rpc('sms_send_now', ['_kind' => 'customer_due', '_id' => $customer->id]);
        $this->assertStringContainsString('just sent', $again['error']);
        $this->assertCount(1, $this->sent('due_reminder'));

        $person = $this->row('personal_ledger_people', ['name' => 'Karim', 'phone' => '01811111111']);
        $this->rpc('create_personal_ledger_transaction', ['p_person_id' => $person['id'], 'p_transaction_type' => 'deposit', 'p_amount' => 900, 'p_account_id' => $cash->id]);
        $this->assertStringContainsString('আপনার 900 টাকা আমানত জমা আছে', $this->rpc('sms_send_now', ['_kind' => 'ledger', '_id' => $person['id']])['message']);
        $this->rpc('create_personal_ledger_transaction', ['p_person_id' => $person['id'], 'p_transaction_type' => 'withdraw', 'p_amount' => 900, 'p_account_id' => $cash->id]);
        $this->rpc('create_personal_ledger_transaction', ['p_person_id' => $person['id'], 'p_transaction_type' => 'hawlat_given', 'p_amount' => 300, 'p_account_id' => $cash->id]);
        $this->assertStringContainsString('হাওলাতের 300 টাকা পাওনা', $this->rpc('sms_send_now', ['_kind' => 'ledger', '_id' => $person['id']])['message']);

        $supplier = Supplier::create(['shop_id' => $this->shop->id, 'name' => 'Dealer', 'phone' => '01911111111', 'opening_balance' => 750]);
        $this->assertStringContainsString('আপনার 750 টাকা পাওনা', $this->rpc('sms_send_now', ['_kind' => 'supplier', '_id' => $supplier->id])['message']);
    }

    public function test_purchases_and_supplier_returns_tell_the_supplier(): void
    {
        [$cash] = $this->selling();
        $supplier = Supplier::create(['shop_id' => $this->shop->id, 'name' => 'Dealer', 'phone' => '01911111111']);
        $product = $this->row('products', ['name' => 'Charger', 'selling_price' => 500, 'purchase_price' => 300, 'cost_price' => 300, 'track_type' => 'quantity', 'product_type' => 'accessory']);
        $buy = fn () => $this->rpc('create_quick_purchase', ['_payload' => ['shop_id' => $this->shop->id, 'supplier_id' => $supplier->id,
            'items' => [['product_id' => $product['id'], 'quantity' => 4, 'unit_cost' => 300]], 'payments' => [['account_id' => $cash->id, 'amount' => 500]]]]);

        $buy();
        $this->assertSame([], $this->sent('purchase'), 'off until the owner switches it on');

        $this->switchOn('purchase', 'purchase_return');
        $buy();
        $this->assertStringContainsString('1,200 টাকার পণ্য কিনেছে। পরিশোধ 500, বাকি 700 টাকা', $this->sent('purchase')[0]);

        $this->rpc('pur_post_return', ['_shop_id' => $this->shop->id, '_supplier_id' => $supplier->id, '_grn_id' => null, '_reason' => 'faulty',
            '_items' => [['product_id' => $product['id'], 'quantity' => 1, 'unit_cost' => 300]]]);
        $this->assertStringContainsString('300 টাকার পণ্য ফেরত দিয়েছে', $this->sent('purchase_return')[0] ?? '');
    }

    public function test_warranty_messages_go_when_received_and_when_back(): void
    {
        [, , $sell] = $this->selling();
        $this->switchOn('warranty');
        [$sale] = $sell(1500);
        $item = SaleItem::where('sale_id', $sale->id)->first();
        DB::table('products')->where('id', $item->product_id)->update(['warranty_duration_months' => 12]);

        $claim = $this->rpc('warranty_create_claim', ['_payload' => ['sale_item_id' => $item->id, 'customer_name' => 'Rahim', 'customer_phone' => '01711111111', 'issue_description' => 'No power']]);
        $this->assertStringContainsString('Cover ওয়ারেন্টি সার্ভিসের জন্য জমা নিয়েছে। ক্লেইম নং '.$claim['claim_no'], $this->sent('warranty')[0] ?? '');
        $this->rpc('warranty_advance_claim', ['_payload' => ['claim_id' => $claim['claim_id'], 'action' => 'send', 'service_center' => 'Company']]);
        $this->assertCount(1, $this->sent('warranty'));
        $this->rpc('warranty_advance_claim', ['_payload' => ['claim_id' => $claim['claim_id'], 'action' => 'receive', 'outcome' => 'repaired', 'customer_charge' => 200]]);
        $this->assertStringContainsString('সার্ভিস চার্জ 200 টাকা', $this->sent('warranty')[1] ?? '');
    }

    public function test_the_owner_names_the_shop_edits_texts_and_runs_reminders(): void
    {
        [, $customer, $sell] = $this->selling();
        $sell(500);
        $admin = User::where('email', 'a@t.test')->first();

        // The shop admin can change neither the gateway nor the texts.
        foreach (['sms_settings' => ['api_key' => 'mine'], 'sms_templates' => ['body' => 'mine']] as $table => $payload) {
            $r = $this->postJson('/api/db/query', ['table' => $table, 'action' => 'update', 'payload' => $payload, 'filters' => [['col' => 'shop_id', 'op' => 'eq', 'val' => $this->shop->id]]]);
            $this->assertNotNull($r->json('error'), $table);
        }
        $this->assertEmpty($this->postJson('/api/db/query', ['table' => 'sms_settings', 'action' => 'select'])->json('data'));
        foreach (['org_sms_templates', 'org_save_sms_template', 'org_save_shop_sms', 'org_run_sms_reminders'] as $name) {
            $this->assertNotNull($this->postJson('/api/db/rpc/'.$name, ['args' => ['_shop' => $this->shop->id]])->json('error'), $name);
        }

        $this->owner();
        $this->rpc('org_save_shop_sms', ['_shop' => $this->shop->id, '_payload' => ['sms_name' => 'কাঞ্চন টেলিকম', 'due_reminder' => ['trigger_days' => 0, 'repeat_days' => 3]]]);
        $this->assertCount(25, $this->rpc('org_sms_templates', ['_shop' => $this->shop->id]));
        $this->rpc('org_save_sms_template', ['_shop' => $this->shop->id, '_type' => 'due_reminder', '_body' => '{shop_name}: {customer_name}, {due_amount} টাকা দিন।', '_enabled' => true]);
        $this->rpc('org_set_shop_sms_event', ['_shop' => $this->shop->id, '_event' => 'due_reminder', '_on' => true]);
        $this->assertSame(1, $this->rpc('org_run_sms_reminders', ['_shop' => $this->shop->id])['sent']);
        $this->assertSame('কাঞ্চন টেলিকম: Rahim, 1,000 টাকা দিন।', $this->sent('due_reminder')[0]);
        $shop = collect($this->rpc('org_get_integrations', [])['shops'])->firstWhere('id', $this->shop->id);
        $this->assertSame(3, $shop['reminders']['due_reminder']['repeat_days']);

        Sanctum::actingAs($admin);
        $this->assertStringContainsString('কাঞ্চন টেলিকম', $this->rpc('sms_compose', ['_kind' => 'customer_due', '_id' => $customer->id])['message']);
    }

    public function test_a_working_shop_key_becomes_the_owners_account(): void
    {
        Sanctum::actingAs($this->member('shop_admin', 'a@t.test'));
        $this->rpc('ensure_sms_defaults', []);
        $migration = require database_path('migrations/2026_12_29_100000_central_sms_account_and_clearer_messages.php');
        SmsSetting::withoutShopScope()->update(['is_enabled' => true, 'api_key' => 'SHOPKEY', 'sender_id' => 'SHOPSENDER', 'updated_at' => now()->subDays(3)]);
        DB::table('organization_settings')->insert(['id' => 1, 'sms_enabled' => true, 'sms_api_key' => \Crypt::encryptString('OLDORG'), 'sms_sender_id' => 'ORG']);
        $key = fn () => \Crypt::decryptString(DB::table('organization_settings')->value('sms_api_key'));

        // Nothing shows the shop key works, so the owner's account stays.
        $migration->up();
        $this->assertSame('OLDORG', $key());

        SmsLog::create(['shop_id' => $this->shop->id, 'recipient_phone' => '8801711111111', 'message_body' => 'x', 'status' => 'sent', 'sent_at' => now()->subDay()]);
        $migration->up();
        $this->assertSame('SHOPKEY', $key());
        $this->assertSame('SHOPSENDER', DB::table('organization_settings')->value('sms_sender_id'));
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
