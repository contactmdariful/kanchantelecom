<?php

namespace Tests\Feature;

use App\Models\{GlobalRole, Profile, Shop, SmsSetting, User, UserActiveShop, UserShopRole};
use App\Services\Org\OrganizationMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrganizationIntegrationsTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;
    private User $owner;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = Shop::create(['name' => 'Alpha', 'code' => 'A1', 'slug' => 'a1', 'status' => 'active']);
        $this->owner = $this->person('o@t.test');
        GlobalRole::create(['user_id' => $this->owner->id, 'role' => 'super_admin']);
        $this->admin = $this->person('a@t.test');
        UserShopRole::create(['user_id' => $this->admin->id, 'shop_id' => $this->shop->id, 'role' => 'shop_admin', 'status' => 'active']);
        UserActiveShop::create(['user_id' => $this->admin->id, 'shop_id' => $this->shop->id]);
    }

    private function person(string $email): User
    {
        $u = User::create(['name' => $email, 'email' => $email, 'password' => Hash::make('secret123')]);
        Profile::create(['user_id' => $u->id, 'full_name' => $email, 'email' => $email, 'status' => 'active']);

        return $u;
    }

    private function rpc(User $user, string $name, array $args = [], array $headers = []): array
    {
        Sanctum::actingAs($user);
        $this->actingAs($user);

        return $this->postJson("/api/db/rpc/$name", ['args' => $args], $headers)->json();
    }

    private function sendSms(): array
    {
        Sanctum::actingAs($this->admin);
        $this->actingAs($this->admin);

        return $this->postJson('/api/functions/send-sms', ['body' => ['recipient_phone' => '01712345678', 'message_body' => 'Hello']],
            ['X-Shop-Id' => $this->shop->id])->json();
    }

    public function test_only_the_owner_sets_up_and_secrets_never_come_back(): void
    {
        $sms = ['sms' => ['enabled' => true, 'api_key' => 'SECRETKEY123456', 'sender_id' => '8809600000000']];
        foreach ([[$this->admin, []], [$this->owner, ['X-Shop-Id' => $this->shop->id]]] as [$user, $headers]) {
            foreach (['org_get_integrations', 'org_save_integrations', 'org_sms_balance'] as $name) {
                $this->assertNotNull($this->rpc($user, $name, ['_payload' => $sms], $headers)['error'], $name);
            }
        }

        $this->assertNull($this->rpc($this->owner, 'org_save_integrations', ['_payload' => $sms + ['email' => [
            'enabled' => true, 'host' => 'mail.example.com', 'port' => 465, 'encryption' => 'ssl', 'username' => 'u', 'password' => 'MAILSECRET', 'from_address' => 'shop@example.com']]])['error']);
        $got = $this->rpc($this->owner, 'org_get_integrations');
        $body = json_encode($got);
        $this->assertStringNotContainsString('SECRETKEY123456', $body);
        $this->assertStringNotContainsString('MAILSECRET', $body);
        $this->assertSame('••••3456', $got['data']['sms']['api_key_hint']);
        $this->assertTrue($got['data']['email']['has_password']);
        $row = DB::table('organization_settings')->first();
        $this->assertStringNotContainsString('SECRETKEY', (string) $row->sms_api_key);
        $this->assertStringNotContainsString('MAILSECRET', (string) $row->smtp_password);

        // Saving again with the secret boxes empty keeps them.
        $this->rpc($this->owner, 'org_save_integrations', ['_payload' => ['sms' => ['enabled' => true, 'api_key' => '', 'sender_id' => '8809600000000']]]);
        $this->assertSame($row->sms_api_key, DB::table('organization_settings')->value('sms_api_key'));
        $this->assertStringNotContainsString('SECRETKEY', DB::table('activity_logs')->pluck('summary')->implode(' '));
    }

    public function test_a_shop_sends_only_when_switched_on_and_uses_the_right_gateway(): void
    {
        Http::fake(['*' => Http::response(['response_code' => 202])]);
        $this->rpc($this->owner, 'org_save_integrations', ['_payload' => ['sms' => ['enabled' => true, 'api_key' => 'ORGKEY', 'sender_id' => 'ORGSENDER']]]);

        // Saving the organization key alone sends nothing.
        $first = $this->sendSms();
        $this->assertSame('sms_disabled', $first['reason'] ?? null, json_encode($first));
        Http::assertNothingSent();

        $this->assertNull($this->rpc($this->owner, 'org_set_shop_sms', ['_shop' => $this->shop->id, '_on' => true])['error']);
        $sent = $this->sendSms();
        $this->assertSame('sent', $sent['status'] ?? null, json_encode($sent));
        Http::assertSent(fn ($r) => $r['api_key'] === 'ORGKEY' && $r['senderid'] === 'ORGSENDER' && $r->url() === 'https://bulksmsbd.net/api/smsapi');

        // One account for every shop: a key left inside a shop is not used while the owner's is set up.
        SmsSetting::withoutShopScope()->where('shop_id', $this->shop->id)->update(['api_key' => 'SHOPKEY', 'sender_id' => 'SHOPSENDER']);
        $this->sendSms();
        Http::assertNotSent(fn ($r) => $r['api_key'] === 'SHOPKEY');

        // Without the owner's account the old shop key still delivers.
        DB::table('organization_settings')->update(['sms_enabled' => false]);
        $this->sendSms();
        Http::assertSent(fn ($r) => $r['api_key'] === 'SHOPKEY' && $r['senderid'] === 'SHOPSENDER');
    }

    public function test_password_reset_by_email(): void
    {
        $this->postJson('/api/auth/forgot-password', ['email' => 'a@t.test'])->assertJson(['configured' => false]);

        $sent = [];
        $this->partialMock(OrganizationMailer::class, function ($mock) use (&$sent) {
            $mock->shouldReceive('ready')->andReturn(true);
            $mock->shouldReceive('siteUrl')->andReturn('https://shop.example.com');
            $mock->shouldReceive('send')->andReturnUsing(function ($to, $subject, $text) use (&$sent) {
                $sent[] = [$to, $text];
            });
        });
        $this->withoutDefer();

        $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@t.test'])->assertJson(['configured' => true]);
        $this->assertSame([], $sent);
        $this->postJson('/api/auth/forgot-password', ['email' => 'a@t.test'])->assertJson(['configured' => true]);
        $this->assertCount(1, $sent);
        preg_match('/token=([A-Za-z0-9]+)/', $sent[0][1], $m);

        Profile::where('user_id', $this->admin->id)->update(['status' => 'pending']);
        $this->postJson('/api/auth/reset-password', ['email' => 'a@t.test', 'token' => 'wrong', 'password' => 'newpassword1'])->assertStatus(422);
        $this->postJson('/api/auth/reset-password', ['email' => 'a@t.test', 'token' => $m[1], 'password' => 'newpassword1'])->assertOk();
        $this->assertTrue(Hash::check('newpassword1', $this->admin->fresh()->password));
        $this->assertSame('active', Profile::where('user_id', $this->admin->id)->value('status'));
        // The link works once.
        $this->postJson('/api/auth/reset-password', ['email' => 'a@t.test', 'token' => $m[1], 'password' => 'newpassword2'])->assertStatus(422);
    }
}
