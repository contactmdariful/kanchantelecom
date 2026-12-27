<?php

namespace Tests\Feature;

use App\Models\{Account, Product, Sale, SaleItem, Shop, StockItem, User, UserActiveShop, UserShopRole, WarrantyClaim};
use App\Services\BdDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WarrantyTest extends TestCase
{
    use RefreshDatabase;

    private function rpc(string $name, array $args, bool $ok = true): mixed
    {
        $body = $this->postJson("/api/db/rpc/{$name}", ["args" => $args])->json();
        $this->assertSame($ok, empty($body['error']), $name.': '.json_encode($body));

        return $ok ? $body['data'] : $body['error']['message'];
    }

    public function test_full_claim_flow_and_rules(): void
    {
        $user = User::create(['name' => 'a', 'email' => 'a@t.test', 'password' => Hash::make('secret123')]);
        $shop = Shop::create(['code' => 'w', 'name' => 'W', 'status' => 'active']);
        UserShopRole::create(['user_id' => $user->id, 'shop_id' => $shop->id, 'role' => 'shop_admin', 'status' => 'active']);
        UserActiveShop::create(['user_id' => $user->id, 'shop_id' => $shop->id]);
        Sanctum::actingAs($user);
        $account = Account::create(['shop_id' => $shop->id, 'name' => 'Cash', 'type' => 'cash', 'opening_balance' => 1000]);
        $product = Product::create(['shop_id' => $shop->id, 'name' => 'Charger', 'warranty_duration_months' => 6]);
        $unit = fn (string $status) => StockItem::create(['shop_id' => $shop->id, 'product_id' => $product->id, 'barcode' => 'B1', 'status' => $status]);
        $line = function (string $date, string $invoice) use ($shop, $product, $unit) {
            $sale = Sale::create(['shop_id' => $shop->id, 'invoice_no' => $invoice, 'date' => $date, 'status' => 'confirmed', 'subtotal' => 100, 'total_amount' => 100, 'paid_amount' => 100]);
            $u = $unit('sold');

            return SaleItem::create(['shop_id' => $shop->id, 'sale_id' => $sale->id, 'product_id' => $product->id, 'stock_item_id' => $u->id, 'quantity' => 1, 'unit_price' => 100, 'total' => 100]);
        };
        $new = $line(BdDate::today(), 'INV-1');
        $old = $line('2025-01-01', 'INV-2');

        $found = collect($this->rpc('warranty_search', ['_query' => 'INV-']))->keyBy('invoice_no');
        $this->assertTrue($found['INV-1']['can_claim']);
        $this->assertSame('Warranty expired', $found['INV-2']['reason']);

        $payload = ['sale_item_id' => $new->id, 'issue_description' => 'No power', 'customer_name' => 'K', 'customer_phone' => '017'];
        $this->rpc('warranty_create_claim', ['_payload' => ['sale_item_id' => $old->id] + $payload], false);
        $this->rpc('warranty_create_claim', ['_payload' => $payload + ['physical_damage' => true]], false);
        $claim = $this->rpc('warranty_create_claim', ['_payload' => $payload]);
        $this->assertSame('WC-0001', $claim['claim_no']);
        $this->assertSame('service_pending', StockItem::find($new->stock_item_id)->status);
        $this->rpc('warranty_create_claim', ['_payload' => $payload], false);
        $this->rpc('cancel_sale', ['_sale_id' => $new->sale_id], false);

        $step = fn (array $p, bool $ok = true) => $this->rpc('warranty_advance_claim', ['_payload' => ['claim_id' => $claim['claim_id']] + $p], $ok);
        $step(['action' => 'deliver'], false);
        $step(['action' => 'send', 'service_center' => 'ACME']);
        $step(['action' => 'receive', 'outcome' => 'replaced', 'company_charge' => 50], false);
        $step(['action' => 'receive', 'outcome' => 'replaced', 'company_charge' => 50, 'customer_charge' => 80, 'account_id' => $account->id]);
        $spare = $unit('in_stock');
        $step(['action' => 'deliver'], false);
        $step(['action' => 'deliver', 'account_id' => $account->id, 'replacement_stock_item_id' => $spare->id]);

        $this->assertSame('damaged', StockItem::find($new->stock_item_id)->status);
        $this->assertSame('sold', $spare->fresh()->status);
        $this->assertEquals(1030, (float) $account->fresh()->current_balance);
        $this->assertSame('delivered', WarrantyClaim::find($claim['claim_id'])->status);
        $this->assertCount(4, WarrantyClaim::find($claim['claim_id'])->history);
        $this->assertSame($spare->id, collect($this->rpc('warranty_search', ['_query' => 'INV-1']))->first()['stock_item_id']);

        $direct = $this->postJson('/api/db/query', ['table' => 'warranty_claims', 'action' => 'insert', 'payload' => ['issue_description' => 'x']])->json();
        $this->assertNotEmpty($direct['error']);

        // Claims from before the workflow get the next free number.
        $legacy = WarrantyClaim::create(['shop_id' => $shop->id, 'claim_date' => '2026-01-01', 'issue_description' => 'old', 'stock_item_id' => $new->stock_item_id]);
        (require database_path('migrations/2026_12_28_000000_number_old_warranty_claims.php'))->up();
        $this->assertSame('WC-0002', $legacy->fresh()->claim_no);
        $this->assertSame('WC-0001', WarrantyClaim::find($claim['claim_id'])->claim_no);
    }
}
