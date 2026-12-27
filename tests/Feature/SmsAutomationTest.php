<?php

namespace Tests\Feature;

use App\Models\{Customer, Due, Sale, Shop, SmsAutomationRule, SmsLog, SmsSetting, SmsTemplate, User, UserActiveShop, UserShopRole};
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
        $this->assertSame(5, SmsTemplate::withoutShopScope()->count());
        $this->assertSame(5, SmsAutomationRule::withoutShopScope()->count());
        $this->assertFalse((bool) SmsSetting::withoutShopScope()->first()->is_enabled);
        $this->assertSame(0, SmsAutomationRule::withoutShopScope()->where('is_enabled', true)->count());
    }

    public function test_run_now_sends_each_due_reminder_once_until_the_repeat_day(): void
    {
        Http::fake(['*' => Http::response(['response_code' => 202])]);
        Sanctum::actingAs($this->member('manager', 'm@t.test'));
        $this->postJson('/api/db/rpc/ensure_sms_defaults', ['args' => []])->assertOk();

        $customer = Customer::create(['shop_id' => $this->shop->id, 'name' => 'Rahim', 'phone' => '01711111111']);
        $sale = Sale::create(['shop_id' => $this->shop->id, 'customer_id' => $customer->id, 'invoice_no' => 'INV-1', 'subtotal' => 500, 'total_amount' => 500, 'paid_amount' => 100, 'due_amount' => 400, 'payment_method' => 'due', 'status' => 'confirmed']);
        $due = Due::create(['shop_id' => $this->shop->id, 'sale_id' => $sale->id, 'customer_id' => $customer->id, 'total_amount' => 500, 'paid_amount' => 100, 'remaining_amount' => 400, 'status' => 'partial']);
        DB::table('dues')->where('id', $due->id)->update(['created_at' => now()->subDays(10)]);

        $run = fn () => $this->postJson('/api/functions/sms-reminder-cron', [])->assertOk()->json();

        $this->assertTrue($run()['skipped'] ?? false, 'nothing is sent while SMS is off');

        SmsSetting::withoutShopScope()->update(['is_enabled' => true, 'api_key' => 'k', 'sender_id' => 's']);
        SmsAutomationRule::withoutShopScope()->where('rule_type', 'due_reminder')->update(['is_enabled' => true]);

        $this->assertSame(1, $run()['due']['sent'] ?? null);
        $this->assertStringContainsString('400 taka', SmsLog::withoutShopScope()->where('status', 'sent')->value('message_body'));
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

    public function test_automatic_messages_obey_the_automation_switch(): void
    {
        Http::fake(['*' => Http::response(['response_code' => 202])]);
        Sanctum::actingAs($this->member('shop_admin', 'a@t.test'));
        $this->postJson('/api/db/rpc/ensure_sms_defaults', ['args' => []])->assertOk();
        SmsSetting::withoutShopScope()->update(['is_enabled' => true, 'api_key' => 'k', 'sender_id' => 's']);

        $send = fn () => $this->postJson('/api/functions/send-sms', [
            'recipient_phone' => '01711111111', 'template_type' => 'payment_received',
            'variables' => ['customer_name' => 'R', 'paid_amount' => '100', 'due_amount' => '300'], 'force' => true,
        ])->json();

        $this->assertSame('rule_disabled', $send()['reason'] ?? null);
        Http::assertNothingSent();

        SmsAutomationRule::withoutShopScope()->where('rule_type', 'payment_received')->update(['is_enabled' => true]);
        $this->assertSame('sent', $send()['status'] ?? null);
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
