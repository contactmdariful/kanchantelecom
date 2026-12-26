<?php

namespace Tests\Feature;

use App\Models\{Account, Customer, Due, Product, Sale, SaleItem, Shop, StockItem, User, UserActiveShop, UserShopRole};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReturnExchangeTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;
    private Account $cash;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::create(['name' => 'a', 'email' => 'a@t.test', 'password' => Hash::make('secret123')]);
        $this->shop = Shop::create(['code' => 'r', 'name' => 'R', 'status' => 'active']);
        UserShopRole::create(['user_id' => $user->id, 'shop_id' => $this->shop->id, 'role' => 'shop_admin', 'status' => 'active']);
        UserActiveShop::create(['user_id' => $user->id, 'shop_id' => $this->shop->id]);
        Sanctum::actingAs($user);
        $this->cash = Account::create(['shop_id' => $this->shop->id, 'name' => 'Cash', 'type' => 'cash', 'opening_balance' => 1000, 'current_balance' => 1000]);
        $this->customer = Customer::create(['shop_id' => $this->shop->id, 'name' => 'K', 'phone' => '017']);
    }

    private function rpc(string $name, array $args, bool $ok = true): mixed
    {
        $body = $this->postJson("/api/db/rpc/{$name}", ['args' => $args])->json();
        $this->assertSame($ok, empty($body['error']), $name.': '.json_encode($body));

        return $ok ? $body['data'] : $body['error']['message'];
    }

    private function unit(string $status): StockItem
    {
        $p = Product::create(['shop_id' => $this->shop->id, 'name' => 'P'.uniqid()]);

        return StockItem::create(['shop_id' => $this->shop->id, 'product_id' => $p->id, 'status' => $status]);
    }

    /** @param int[] $prices */
    private function invoice(array $prices, float $paid, float $discount = 0): array
    {
        $sub = array_sum($prices);
        $total = $sub - $discount;
        $sale = Sale::create(['shop_id' => $this->shop->id, 'customer_id' => $this->customer->id, 'invoice_no' => 'I-'.uniqid(),
            'status' => 'confirmed', 'subtotal' => $sub, 'discount_amount' => $discount, 'total_amount' => $total,
            'paid_amount' => $paid, 'due_amount' => $total - $paid]);
        if ($total > $paid) {
            Due::create(['shop_id' => $this->shop->id, 'customer_id' => $this->customer->id, 'sale_id' => $sale->id,
                'total_amount' => $total, 'paid_amount' => $paid, 'remaining_amount' => $total - $paid, 'status' => 'pending']);
        }
        $lines = array_map(function ($price) use ($sale) {
            $u = $this->unit('sold');

            return SaleItem::create(['shop_id' => $this->shop->id, 'sale_id' => $sale->id, 'product_id' => $u->product_id,
                'stock_item_id' => $u->id, 'quantity' => 1, 'unit_price' => $price, 'total' => $price]);
        }, $prices);

        return [$sale, $lines];
    }

    private function exchange(Sale $sale, SaleItem $line, float $value, ?float $newPrice, float $money, bool $ok = true): mixed
    {
        $unit = $newPrice === null ? null : $this->unit('in_stock');

        return $this->rpc('process_return_exchange', ['_payload' => [
            'sale_id' => $sale->id, 'reason' => 'change',
            'return_items' => [['sale_item_id' => $line->id, 'stock_item_id' => $line->stock_item_id, 'quantity' => 1, 'return_price' => $value]],
            'exchange_items' => $unit ? [['stock_item_id' => $unit->id, 'product_id' => $unit->product_id, 'quantity' => 1, 'unit_price' => $newPrice]] : [],
            'payments' => $money != 0 ? [['account_id' => $this->cash->id, 'amount' => $money]] : [],
        ]], $ok);
    }

    private function balance(): float
    {
        return (float) $this->cash->fresh()->current_balance;
    }

    public function test_dearer_item_customer_pays_the_difference(): void
    {
        [$sale, [$line]] = $this->invoice([500], 500);
        $start = $this->balance();
        $res = $this->exchange($sale, $line, 500, 600, 100);
        $new = Sale::find($res['exchange_sale_id']);
        $this->assertEquals([600, 600, 0], [(float) $new->total_amount, (float) $new->paid_amount, (float) $new->due_amount]);
        $this->assertSame($start + 100, $this->balance());
    }

    public function test_cheaper_item_customer_gets_money_back(): void
    {
        [$sale, [$line]] = $this->invoice([500], 500);
        $start = $this->balance();
        // Handing back the wrong amount is refused and changes nothing.
        $this->exchange($sale, $line, 500, 350, -50, false);
        $this->exchange($sale, $line, 500, 350, 0, false);
        $this->assertSame($start, $this->balance());
        $res = $this->exchange($sale, $line, 500, 350, -150);
        $this->assertEquals(350, (float) Sale::find($res['exchange_sale_id'])->paid_amount);
        $this->assertSame($start - 150, $this->balance());
    }

    public function test_old_due_is_cleared_before_any_refund(): void
    {
        [$sale, [$a]] = $this->invoice([500, 500], 600);
        $this->exchange($sale, $a, 500, null, -500, false);
        $res = $this->exchange($sale, $a, 500, null, -100);
        $this->assertEquals(400, $res['resolved_due']);
        $sale->refresh();
        $this->assertEquals([500, 500, 0], [(float) $sale->total_amount, (float) $sale->paid_amount, (float) $sale->due_amount]);
        $this->assertEquals(0, (float) Due::where('sale_id', $sale->id)->value('remaining_amount'));
    }

    public function test_second_return_on_a_discounted_invoice_keeps_the_right_value(): void
    {
        [$sale, [$a, $b]] = $this->invoice([500, 500], 900, 100);
        $rows = collect($this->rpc('get_sale_items_for_return', ['_sale_id' => $sale->id]))->keyBy('id');
        $this->assertEquals([450, 450], [$rows[$a->id]['remaining_value'], $rows[$b->id]['remaining_value']]);
        $this->exchange($sale, $a, 500, null, -500, false);
        foreach ([$a, $b] as $line) {
            $rows = collect($this->rpc('get_sale_items_for_return', ['_sale_id' => $sale->id]))->keyBy('id');
            $this->assertEquals(450, $rows[$line->id]['remaining_value']);
            $this->exchange($sale, $line, 450, null, -450);
        }
        $this->assertSame('returned', $sale->fresh()->status);
    }
}
