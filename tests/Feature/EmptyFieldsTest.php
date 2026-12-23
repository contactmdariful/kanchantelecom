<?php

namespace Tests\Feature;

use App\Models\{Product, Shop, User, UserActiveShop, UserShopRole};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Forms send '' for blank fields; going through HTTP so the middleware runs. */
class EmptyFieldsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $shop = Shop::create(['name' => 'S', 'code' => 'S1', 'slug' => 's1', 'status' => 'active']);
        $user = User::create(['name' => 'a', 'email' => 'a@t.test', 'password' => Hash::make('secret123')]);
        UserShopRole::create(['user_id' => $user->id, 'shop_id' => $shop->id, 'role' => 'shop_admin', 'status' => 'active']);
        UserActiveShop::create(['user_id' => $user->id, 'shop_id' => $shop->id]);
        Sanctum::actingAs($user);
    }

    private function db(array $spec): array
    {
        $body = $this->postJson('/api/db/query', $spec + ['select' => '*', 'single' => true])->json();
        $this->assertNull($body['error'] ?? null, json_encode($body));

        return $body['data'];
    }

    public function test_product_saves_with_blank_model_and_sku_and_can_be_cleared(): void
    {
        $p = $this->db(['table' => 'products', 'action' => 'insert', 'payload' => [
            'name' => 'LCD', 'model' => '', 'sku' => '', 'barcode' => '', 'brand_id' => '', 'offer_price' => '',
            'warranty_duration_months' => null, 'selling_price' => 10,
        ]]);
        $this->assertSame('', $p['model']);
        $this->assertNull(Product::find($p['id'])->brand_id);

        foreach ([['model' => ''], ['model' => null, 'sku' => null]] as $payload) {
            $u = $this->db(['table' => 'products', 'action' => 'update', 'payload' => $payload, 'filters' => [['col' => 'id', 'op' => 'eq', 'value' => $p['id']]]]);
            $this->assertSame('', $u['model']);
        }
    }

    public function test_omitted_dates_and_blank_text_are_accepted_on_common_forms(): void
    {
        foreach ([
            'customers' => ['name' => 'C', 'phone' => '', 'address' => '', 'email' => ''],
            'suppliers' => ['name' => 'S', 'phone' => '', 'address' => ''],
            'brands' => ['name' => 'B'],
            'categories' => ['name' => 'K', 'parent_id' => ''],
            'accounts' => ['name' => 'A', 'account_type' => 'cash', 'account_number' => ''],
        ] as $table => $payload) {
            $this->db(['table' => $table, 'action' => 'insert', 'payload' => $payload]);
        }
        $e = $this->db(['table' => 'expenses', 'action' => 'insert', 'payload' => ['category' => 'Tea', 'amount' => 20, 'note' => '', 'account_id' => \App\Models\Account::first()->id]]);
        $this->assertNotEmpty($e['date']);
    }
}
