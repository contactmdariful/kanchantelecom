<?php

namespace Tests\Feature;

use App\Models\{GlobalRole, Profile, Shop, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The Organization Portal functions, through HTTP as the screens call them. */
class AdminFunctionsTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = User::create(['name' => 's', 'email' => 's@t.test', 'password' => Hash::make('secret123')]);
        GlobalRole::create(['user_id' => $this->super->id, 'role' => 'super_admin']);
        Sanctum::actingAs($this->super);
    }

    private function call_(string $name, array $body, int $status = 200): array
    {
        $res = $this->postJson("/api/functions/{$name}", ['body' => $body]);
        $this->assertSame($status, $res->status(), $name.': '.$res->getContent());

        return $res->json();
    }

    public function test_shop_and_admin_lifecycle(): void
    {
        $created = $this->call_('create-shop-with-admin', [
            'shop' => ['name' => 'N', 'code' => 'n1'],
            'admin' => ['full_name' => 'Ad', 'email' => 'ad@t.test', 'phone' => '01711111111', 'password' => 'Temp12345'],
        ]);
        $shop = $created['shop']['id'];
        $who = ['user_id' => $created['admin']['user_id'], 'shop_id' => $shop];

        $first = $this->call_('send-shop-invitation', $who + ['channel' => 'email']);
        $again = $this->call_('send-shop-invitation', $who + ['channel' => 'email']);
        $this->assertTrue($again['resent']);
        $this->assertNotSame($first['temp_password'], $again['temp_password']);
        $this->assertTrue(Hash::check($again['temp_password'], User::find($who['user_id'])->password));

        $reset = $this->call_('reset-shop-admin-password', $who);
        $this->assertTrue(Hash::check($reset['temp_password'], User::find($who['user_id'])->password));
        foreach (['suspend' => 'suspended', 'reactivate' => 'active', 'disable' => 'disabled'] as $action => $status) {
            $this->assertSame($status, $this->call_('manage-shop-admin-lifecycle', $who + ['action' => $action])['status']);
        }
        $this->call_('cancel-shop-invitation', $who);

        $this->assertSame('critical', $this->call_('manage-shop-lifecycle', ['action' => 'report', 'shop_id' => $shop])['report']['risk_level']);
        $this->call_('manage-shop-lifecycle', ['action' => 'session_details', 'shop_id' => $shop]);
        foreach (['suspend' => 'suspended', 'reactivate' => 'active', 'archive' => 'archived'] as $action => $status) {
            $this->call_('manage-shop-lifecycle', ['action' => $action, 'shop_id' => $shop]);
            $this->assertSame($status, Shop::find($shop)->status);
        }
        $this->call_('manage-shop-lifecycle', ['action' => 'purge', 'shop_id' => $shop, 'confirm_code' => 'N1'], 400);
        $this->assertNotNull(Shop::find($shop));
    }

    public function test_organization_user_is_created_and_others_are_refused(): void
    {
        $body = ['user' => ['full_name' => 'O', 'email' => 'o@t.test', 'phone' => '01722222222', 'password' => 'Temp12345', 'role' => 'auditor']];
        $out = $this->call_('create-organization-user', $body);
        $this->assertTrue((bool) Profile::where('user_id', $out['user']['user_id'])->value('must_change_password'));
        $this->call_('create-organization-user', $body, 409);

        Sanctum::actingAs(User::find($out['user']['user_id']));
        $this->call_('create-organization-user', $body, 403);
        $this->call_('manage-shop-lifecycle', ['action' => 'archive', 'shop_id' => 'x'], 403);
    }
}
