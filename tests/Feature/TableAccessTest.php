<?php

namespace Tests\Feature;

use App\Models\{Account, GlobalRole, Profile, Shop, Transaction, User, UserActiveShop, UserShopRole};
use App\Services\Db\QueryExecutor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TableAccessTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, Shop $shop): User
    {
        $u = User::create(['name' => $role, 'email' => uniqid().'@t.test', 'password' => Hash::make('secret123')]);
        Profile::create(['user_id' => $u->id, 'full_name' => $role, 'email' => $u->email, 'status' => 'active']);
        UserShopRole::create(['user_id' => $u->id, 'shop_id' => $shop->id, 'role' => $role, 'status' => 'active']);
        UserActiveShop::create(['user_id' => $u->id, 'shop_id' => $shop->id]);

        return $u;
    }

    private function shop(string $n): Shop
    {
        return Shop::create(['name' => $n, 'code' => $n, 'slug' => strtolower($n), 'status' => 'active']);
    }

    private function q(string $table, string $action, array $extra = []): array
    {
        return app(QueryExecutor::class)->run(['table' => $table, 'action' => $action] + $extra);
    }

    public function test_sensitive_tables_and_escalation_are_blocked(): void
    {
        $a = $this->shop('AAA');
        $cashier = $this->user('cashier', $a);
        $this->actingAs($cashier);

        foreach (['users', 'personal_access_tokens', 'migrations'] as $t) {
            $this->assertNotNull($this->q($t, 'select')['error'], $t);
        }
        $this->assertNotNull($this->q('global_roles', 'insert', ['payload' => ['user_id' => $cashier->id, 'role' => 'super_admin']])['error']);
        $this->assertSame(0, GlobalRole::count());
        $this->assertNotNull($this->q('user_shop_roles', 'insert', ['payload' => ['user_id' => $cashier->id, 'role' => 'shop_admin']])['error']);
        $this->q('user_shop_roles', 'update', ['filters' => [['col' => 'user_id', 'op' => 'eq', 'value' => $cashier->id]], 'payload' => ['role' => 'shop_admin']]);
        $this->assertSame('cashier', UserShopRole::withoutGlobalScopes()->where('user_id', $cashier->id)->value('role'));
        $this->assertNotNull($this->q('accounts', 'select', ['filters' => [['col' => '1=1) or (1', 'op' => 'ilike', 'value' => 'x']]])['error']);
    }

    public function test_shop_isolation_on_writes(): void
    {
        $a = $this->shop('AAA');
        $b = $this->shop('BBB');
        $admin = $this->user('shop_admin', $a);
        $foreign = Account::create(['shop_id' => $b->id, 'name' => 'B cash', 'account_type' => 'cash', 'opening_balance' => 10, 'current_balance' => 10]);
        $this->actingAs($admin);

        $r = $this->q('accounts', 'insert', ['select' => '*', 'payload' => ['shop_id' => $b->id, 'name' => 'x', 'account_type' => 'cash']]);
        $this->assertSame($a->id, $r['data']['shop_id']);
        $this->q('accounts', 'delete', ['filters' => [['col' => 'id', 'op' => 'eq', 'value' => $foreign->id]]]);
        $this->assertNotNull(Account::withoutGlobalScopes()->find($foreign->id));
        $this->assertNotNull($this->q('accounts', 'delete')['error']);
    }

    public function test_balance_stays_derived_from_ledger(): void
    {
        $a = $this->shop('AAA');
        $this->actingAs($this->user('shop_admin', $a));
        $acc = Account::create(['name' => 'cash', 'account_type' => 'cash', 'opening_balance' => 1000, 'current_balance' => 1000]);
        $byId = ['filters' => [['col' => 'id', 'op' => 'eq', 'value' => $acc->id]]];

        // The frontend's supplier-payment sequence: insert the debit, re-read, subtract again.
        $tx = $this->q('transactions', 'insert', ['select' => '*', 'payload' => ['account_id' => $acc->id, 'type' => 'debit', 'amount' => 300]])['data'];
        $this->q('accounts', 'update', $byId + ['payload' => ['current_balance' => 700 - 300]]);
        $this->assertEquals(700, $acc->fresh()->current_balance);

        $this->q('transactions', 'delete', ['filters' => [['col' => 'id', 'op' => 'eq', 'value' => $tx['id']]]]);
        $this->assertEquals(1000, $acc->fresh()->current_balance);
    }

    public function test_cashier_cannot_change_prices_and_registration_is_closed(): void
    {
        $a = $this->shop('AAA');
        $this->actingAs($this->user('cashier', $a));
        $p = $this->q('products', 'insert', ['select' => '*', 'payload' => ['name' => 'Phone', 'selling_price' => 100]]);
        $this->assertNull($p['error']);
        $this->q('products', 'update', ['filters' => [['col' => 'id', 'op' => 'eq', 'value' => $p['data']['id']]], 'payload' => ['selling_price' => 1]]);
        $this->assertEquals(100, \App\Models\Product::find($p['data']['id'])->selling_price);

        $this->postJson('/api/auth/register', ['name' => 'x', 'email' => 'x@x.test', 'password' => 'password123'])->assertStatus(403);
    }

    public function test_uploads_accept_only_images_and_pdfs(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $user = \App\Models\User::create(['name' => 'x', 'email' => 'x@t.test', 'password' => 'x']);
        \App\Models\GlobalRole::create(['user_id' => $user->id, 'role' => 'super_admin']);
        $service = app(\App\Services\Storage\ObjectStorageService::class);
        foreach (['s/evil.php', 's/evil.php.jpg', 's/.htaccess', 's/a.svg'] as $path) {
            try {
                $service->upload($user->id, 'purchase-memos', $path, \Illuminate\Http\UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;'));
                $this->fail($path);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(422, $e->getStatusCode());
            }
        }
        $service->upload($user->id, 'purchase-memos', 's/memo.png', \Illuminate\Http\UploadedFile::fake()->image('memo.png'));
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists('purchase-memos/s/memo.png');
    }
}
