<?php

namespace Tests\Feature;

use App\Models\{Account, Due, GlobalRole, Product, Sale, Shop, StockItem, Transaction, User, UserActiveShop, UserShopRole};
use App\Services\Db\RpcDispatcher;
use App\Services\Sales\CancelSaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ServiceModuleTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;
    private Shop $other;
    private User $admin;
    private User $tech;
    private User $sales;
    private Account $cash;
    private string $part;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = Shop::create(['name' => 'Alpha', 'code' => 'A1', 'slug' => 'a1', 'status' => 'active']);
        $this->other = Shop::create(['name' => 'Beta', 'code' => 'B1', 'slug' => 'b1', 'status' => 'active']);
        $this->admin = $this->member('a@t.test', 'shop_admin');
        $this->tech = $this->member('t@t.test', 'technician');
        $this->sales = $this->member('s@t.test', 'sales_staff');
        $this->actingAs($this->admin);
        $this->cash = Account::create(['name' => 'Cash', 'account_type' => 'cash', 'status' => 'active', 'opening_balance' => 1000, 'current_balance' => 1000]);
        $p = Product::create(['name' => 'Display A12', 'selling_price' => 900, 'purchase_price' => 500, 'cost_price' => 500, 'track_type' => 'quantity', 'product_type' => 'accessory']);
        $this->part = $p->id;
        foreach ([1, 2, 3] as $i) {
            StockItem::create(['product_id' => $p->id, 'cost_price' => 500, 'barcode' => "D$i", 'status' => 'in_stock']);
        }
    }

    private function member(string $email, string $role, ?Shop $shop = null): User
    {
        $shop ??= $this->shop;
        $u = User::create(['name' => $email, 'email' => $email, 'password' => Hash::make('secret123')]);
        UserShopRole::create(['user_id' => $u->id, 'shop_id' => $shop->id, 'role' => $role, 'status' => 'active']);
        UserActiveShop::create(['user_id' => $u->id, 'shop_id' => $shop->id]);
        DB::table('profiles')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $u->id, 'full_name' => $email, 'email' => $email, 'status' => 'active']);

        return $u;
    }

    private function rpc(string $fn, array $args = [], ?User $as = null): array
    {
        $as ??= $this->admin;
        $this->actingAs($as);

        return app(RpcDispatcher::class)->dispatch($fn, $args, $as->id);
    }

    private function ok(string $fn, array $args = [], ?User $as = null): mixed
    {
        $r = $this->rpc($fn, $args, $as);
        $this->assertNull($r['error'], $fn.': '.json_encode($r['error']));

        return $r['data'];
    }

    private function refused(string $fn, array $args, string $why, ?User $as = null): void
    {
        $r = $this->rpc($fn, $args, $as);
        $this->assertNotNull($r['error'], "$fn should be refused");
        $this->assertStringContainsStringIgnoringCase($why, $r['error']['message']);
    }

    private function job(array $extra = []): string
    {
        return $this->ok('service_create', ['_payload' => $extra + [
            'customer_name' => 'Karim', 'customer_phone' => '01711000000', 'device' => 'Samsung A12',
            'problem' => 'Display broken', 'price' => 1500, 'account_id' => $this->cash->id,
        ]])['job_id'];
    }

    private function mark(string $job, string $status, string $note = '', ?User $as = null): void
    {
        $this->ok('service_set_status', ['_payload' => ['job_id' => $job, 'status' => $status, 'note' => $note]], $as);
    }

    private function inStock(): int
    {
        return StockItem::withoutShopScope()->where('product_id', $this->part)->where('status', 'in_stock')->count();
    }

    private function balance(): float
    {
        return (float) DB::table('accounts')->where('id', $this->cash->id)->value('current_balance');
    }

    public function test_intake_requires_model_problem_and_mobile_but_not_imei(): void
    {
        $base = ['customer_name' => 'K', 'customer_phone' => '01711000000', 'device' => 'M', 'problem' => 'P'];
        foreach (['device' => 'model', 'problem' => 'problem', 'customer_name' => 'name'] as $f => $why) {
            $this->refused('service_create', ['_payload' => [$f => ''] + $base], $why);
        }
        $this->refused('service_create', ['_payload' => ['customer_phone' => '123'] + $base], '11-digit');
        $a = $this->ok('service_create', ['_payload' => $base + ['client_key' => 'k1']]);
        $b = $this->ok('service_create', ['_payload' => $base + ['client_key' => 'k1']]);
        $this->assertSame($a['job_id'], $b['job_id']);
        $this->assertSame('SV-0001', $a['job_no']);
        $this->assertSame('SV-0002', $this->ok('service_create', ['_payload' => $base])['job_no']);
        // Same number typed differently is the same customer.
        $this->ok('service_create', ['_payload' => ['customer_phone' => '+880 1711-000000'] + $base]);
        $this->assertSame(1, DB::table('customers')->where('shop_id', $this->shop->id)->where('phone', '01711000000')->count());
        $this->assertCount(3, $this->ok('service_list', ['_payload' => ['search' => '01711000000']])['jobs']);
    }

    public function test_parts_leave_stock_and_delivery_makes_one_invoice_with_profit(): void
    {
        $job = $this->job(['advance' => 500]);
        $this->assertSame(1500.0, $this->balance());

        $this->assertSame('Display A12', $this->ok('service_search_parts', ['_search' => 'disp'], $this->tech)[0]['name']);
        $this->ok('service_add_part', ['_payload' => ['job_id' => $job, 'product_id' => $this->part, 'quantity' => 2]], $this->tech);
        $this->assertSame(1, $this->inStock());
        $this->refused('service_add_part', ['_payload' => ['job_id' => $job, 'product_id' => $this->part, 'quantity' => 2]], 'Only 1');

        $seen = $this->ok('service_get', ['_job_id' => $job], $this->tech);
        $this->assertArrayNotHasKey('unit_cost', $seen['parts'][0]);
        $this->assertNull($seen['parts_cost']);

        $this->ok('service_remove_part', ['_payload' => ['job_id' => $job, 'part_id' => $seen['parts'][1]['id']]], $this->tech);
        $this->assertSame(2, $this->inStock());

        $this->refused('service_deliver', ['_payload' => ['job_id' => $job, 'final_price' => 1400]], 'Ready');
        $this->mark($job, 'ready', '', $this->tech);
        $this->refused('service_deliver', ['_payload' => ['job_id' => $job, 'final_price' => 1400, 'paid_now' => 1000, 'account_id' => $this->cash->id]], 'left to pay');
        $done = $this->ok('service_deliver', ['_payload' => ['job_id' => $job, 'final_price' => 1400, 'paid_now' => 600, 'account_id' => $this->cash->id]], $this->sales);

        $sale = Sale::withoutShopScope()->find($done['sale_id']);
        $this->assertSame([1400.0, 1100.0, 300.0], [(float) $sale->total_amount, (float) $sale->paid_amount, (float) $sale->due_amount]);
        $due = Due::withoutShopScope()->where('sale_id', $sale->id)->first();
        $this->assertSame([1100.0, 300.0], [(float) $due->paid_amount, (float) $due->remaining_amount]);
        $this->assertSame(2100.0, $this->balance());
        $items = DB::table('sale_items')->where('sale_id', $sale->id)->get();
        $this->assertCount(1, $items);
        $this->assertSame(900.0, (float) $items[0]->profit_amount);
        $this->assertSame(['service', 500.0], [$items[0]->extra_line_kind, (float) $items[0]->total_cost]);
        $this->assertSame(1, StockItem::withoutShopScope()->where('sale_id', $sale->id)->where('status', 'sold')->count());
        $this->assertSame(2, $this->inStock());

        $report = $this->ok('service_report', []);
        $this->assertSame([1400.0, 500.0, 900.0], [$report['totals']['income'], $report['totals']['parts_cost'], $report['totals']['profit']]);
        $this->refused('service_set_status', ['_payload' => ['job_id' => $job, 'status' => 'repairing']], 'already');
        $this->refused('service_deliver', ['_payload' => ['job_id' => $job, 'final_price' => 1400]], 'already');

        // The ordinary invoice cancel also gives the money back.
        $this->actingAs($this->admin);
        app(CancelSaleService::class)->run($this->admin->id, $sale->id);
        $this->assertSame(1000.0, $this->balance());
        $this->assertSame(0.0, $this->ok('service_report', [])['totals']['income']);
    }

    public function test_parts_on_jobs_are_not_reported_as_missing_stock(): void
    {
        $delta = function (): int {
            $metrics = new \ReflectionMethod(\App\Services\Inventory\InventoryDriftScanService::class, 'computeMetrics');
            $rows = $metrics->invoke(app(\App\Services\Inventory\InventoryDriftScanService::class), $this->shop->id);

            return collect($rows)->firstWhere('product_id', $this->part)['delta'];
        };
        $before = $delta();
        $job = $this->job();
        $this->ok('service_add_part', ['_payload' => ['job_id' => $job, 'product_id' => $this->part, 'quantity' => 2]]);
        $this->assertSame($before, $delta());
        $this->mark($job, 'ready');
        $this->ok('service_deliver', ['_payload' => ['job_id' => $job, 'final_price' => 0]]);
        $this->assertSame($before, $delta());
    }

    public function test_advance_larger_than_the_final_price_is_returned(): void
    {
        $job = $this->job(['advance' => 1000]);
        $this->mark($job, 'ready');
        $done = $this->ok('service_deliver', ['_payload' => ['job_id' => $job, 'final_price' => 700, 'account_id' => $this->cash->id]]);
        $this->assertSame(300.0, (float) $done['returned_to_customer']);
        $this->assertSame(1700.0, $this->balance());
        $sale = Sale::withoutShopScope()->find($done['sale_id']);
        $this->assertSame([700.0, 700.0, 0.0], [(float) $sale->total_amount, (float) $sale->paid_amount, (float) $sale->due_amount]);
        $this->assertSame(0, Due::withoutShopScope()->where('sale_id', $sale->id)->count());
    }

    public function test_calls_and_the_waiting_time_follow_the_job(): void
    {
        $job = $this->job();
        $row = fn () => DB::table('service_jobs')->where('id', $job)->first();
        $this->assertNotNull($row()->status_since);
        $this->mark($job, 'ready');
        $ready = $row()->ready_at;
        $this->assertNotNull($ready);

        $this->ok('service_log_call', ['_payload' => ['job_id' => $job, 'result' => 'no_answer']]);
        $this->assertNull($row()->informed_at);
        $this->refused('service_log_call', ['_payload' => ['job_id' => $job, 'result' => 'coming']], 'day the customer');
        $this->refused('service_log_call', ['_payload' => ['job_id' => $job, 'result' => 'coming', 'coming_on' => '2000-01-01']], 'past');
        $day = now('Asia/Dhaka')->addDay()->toDateString();
        $this->ok('service_log_call', ['_payload' => ['job_id' => $job, 'result' => 'coming', 'coming_on' => $day]], $this->tech);
        $this->assertSame($day, $row()->pickup_on);
        $this->assertNotNull($row()->informed_at);
        $this->assertSame($day, $this->ok('service_get', ['_job_id' => $job])['job']['pickup_on']);

        $this->mark($job, 'not_repaired', 'No spare');
        $this->assertSame($ready, $row()->ready_at);
        $this->mark($job, 'repairing');
        $this->assertNull($row()->ready_at);
        $this->assertNull($row()->pickup_on);
        $this->assertNull($row()->informed_at);
    }

    public function test_hold_needs_a_reason_and_price_change_needs_the_customers_yes(): void
    {
        $job = $this->job();
        $this->refused('service_set_status', ['_payload' => ['job_id' => $job, 'status' => 'hold']], 'why', $this->tech);
        $this->mark($job, 'hold', 'Called, customer will tell tomorrow', $this->tech);
        $this->refused('service_set_price', ['_payload' => ['job_id' => $job, 'price' => 1800]], 'agreed', $this->tech);
        $this->ok('service_set_price', ['_payload' => ['job_id' => $job, 'price' => 1800, 'note' => 'Battery also bad, customer agreed']], $this->tech);
        $got = $this->ok('service_get', ['_job_id' => $job]);
        $this->assertSame(1800.0, $got['job']['price']);
        $this->assertSame(['price', 'status', 'created'], array_column($got['events'], 'type'));
    }

    public function test_not_repaired_and_cancel_return_parts_and_advance(): void
    {
        $job = $this->job(['advance' => 200]);
        $this->mark($job, 'not_repaired', 'Board damaged');
        $done = $this->ok('service_deliver', ['_payload' => ['job_id' => $job, 'final_price' => 0, 'account_id' => $this->cash->id]]);
        $this->assertSame('returned', $done['status']);
        $this->assertNull($done['sale_id']);
        $this->assertSame(1000.0, $this->balance());

        $job = $this->job(['advance' => 200]);
        $this->ok('service_add_part', ['_payload' => ['job_id' => $job, 'product_id' => $this->part]]);
        $this->refused('service_cancel', ['_payload' => ['job_id' => $job, 'note' => 'x']], 'admin or manager', $this->sales);
        $this->ok('service_cancel', ['_payload' => ['job_id' => $job, 'note' => 'Wrong entry', 'account_id' => $this->cash->id]]);
        $this->assertSame(3, $this->inStock());
        $this->assertSame(1000.0, $this->balance());
    }

    public function test_technician_can_do_repair_work_but_no_money(): void
    {
        $job = $this->job();
        $this->mark($job, 'repairing', '', $this->tech);
        $this->assertSame($this->tech->id, DB::table('service_jobs')->where('id', $job)->value('technician_id'));
        foreach (['service_create', 'service_deliver', 'service_add_advance', 'service_refund_advance', 'service_update'] as $fn) {
            $this->refused($fn, ['_payload' => ['job_id' => $job]], 'counter', $this->tech);
        }
        $this->refused('service_report', [], 'report', $this->tech);
    }

    public function test_technician_login_is_shut_out_of_everything_else(): void
    {
        $this->job();
        $token = $this->tech->createToken('t')->plainTextToken;
        // Forget the admin who booked the job in, so the token alone decides.
        $this->app['auth']->forgetGuards();
        $h = ['Authorization' => "Bearer $token", 'X-Shop-Id' => $this->shop->id];
        $query = fn (array $body) => $this->withHeaders($h)->postJson('/api/db/query', $body);

        foreach (['sales', 'accounts', 'customers', 'products', 'stock_items', 'transactions', 'suppliers'] as $table) {
            $query(['table' => $table, 'action' => 'select'])->assertJsonPath('error.code', '42501')->assertJsonPath('data', null);
        }
        $query(['table' => 'shops', 'action' => 'select', 'select' => '*, sales(*)'])->assertJsonPath('error.code', '42501');
        $query(['table' => 'accounts', 'action' => 'insert', 'payload' => ['name' => 'x']])->assertJsonPath('error.code', '42501');
        $query(['table' => 'shops', 'action' => 'select'])->assertJsonPath('error', null);
        $this->withHeaders($h)->postJson('/api/db/rpc/complete_pos_sale', ['args' => []])->assertJsonPath('error.code', '42501');
        $this->withHeaders($h)->postJson('/api/db/rpc/atomic_batch', ['args' => []])->assertJsonPath('error.code', '42501');
        $this->withHeaders($h)->postJson('/api/sales/pos', [])->assertStatus(403);
        $this->withHeaders($h)->getJson('/api/reports/sales-summary')->assertStatus(403);
        $this->withHeaders($h)->postJson('/api/functions/send-sms', [])->assertStatus(403);
        $this->withHeaders($h)->postJson('/api/db/rpc/service_list', ['args' => ['_payload' => []]])->assertJsonPath('error', null)->assertJsonCount(1, 'data.jobs');
        $this->withHeaders($h)->getJson('/api/data-version')->assertOk();
    }

    public function test_one_shop_never_touches_anothers_jobs_and_the_switch_keeps_data(): void
    {
        $job = $this->job();
        $b = $this->member('b@t.test', 'shop_admin', $this->other);
        $this->assertSame([], $this->ok('service_list', ['_payload' => ['view' => 'all']], $b)['jobs']);
        $this->refused('service_get', ['_job_id' => $job], 'not found', $b);
        $this->refused('service_set_status', ['_payload' => ['job_id' => $job, 'status' => 'ready']], 'not found', $b);

        $owner = User::create(['name' => 'o', 'email' => 'o@t.test', 'password' => Hash::make('secret123')]);
        GlobalRole::create(['user_id' => $owner->id, 'role' => 'super_admin']);
        $this->refused('service_set_shop_switch', ['_shop' => $this->shop->id, '_on' => false], 'Super Admin');
        $this->ok('service_set_shop_switch', ['_shop' => $this->shop->id, '_on' => false], $owner);
        $this->assertFalse($this->ok('service_status')['enabled']);
        $this->refused('service_list', [], 'switched off');
        $this->assertTrue($this->ok('service_status', [], $b)['enabled']);
        $this->ok('service_set_shop_switch', ['_shop' => $this->shop->id, '_on' => true], $owner);
        $this->assertCount(1, $this->ok('service_list', [])['jobs']);
    }

    private function photo(): string
    {
        $img = imagecreatetruecolor(40, 30);
        ob_start();
        imagejpeg($img);

        return 'data:image/jpeg;base64,'.base64_encode(ob_get_clean());
    }

    public function test_screen_lock_is_encrypted_hidden_from_other_screens_and_forgotten_at_delivery(): void
    {
        $job = $this->job(['lock_code' => '4821', 'lock_pattern' => '14789']);
        $raw = DB::table('service_jobs')->where('id', $job)->first();
        $this->assertStringNotContainsString('4821', $raw->lock_code);
        $got = $this->ok('service_get', ['_job_id' => $job], $this->tech);
        $this->assertSame(['4821', '14789'], [$got['job']['lock_code'], $got['job']['lock_pattern']]);
        $this->assertArrayNotHasKey('lock_code', $this->ok('service_list', ['_payload' => []])['jobs'][0]);
        $this->ok('service_update', ['_payload' => ['job_id' => $job, 'lock_code' => '9999', 'lock_pattern' => '']]);
        $got = $this->ok('service_get', ['_job_id' => $job]);
        $this->assertSame(['9999', null], [$got['job']['lock_code'], $got['job']['lock_pattern']]);
        $this->assertStringNotContainsString('9999', json_encode($got['events']));
        $this->refused('service_update', ['_payload' => ['job_id' => $job, 'lock_pattern' => '1123']], 'pattern');
        $this->mark($job, 'ready');
        $this->ok('service_deliver', ['_payload' => ['job_id' => $job, 'final_price' => 0]]);
        $this->assertNull(DB::table('service_jobs')->where('id', $job)->value('lock_code'));
    }

    public function test_photos_are_private_limited_and_removed_a_week_after_closing(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $job = $this->job();
        foreach (range(1, 4) as $i) {
            $this->ok('service_add_photo', ['_payload' => ['job_id' => $job, 'data' => $this->photo()]], $this->tech);
        }
        $this->refused('service_add_photo', ['_payload' => ['job_id' => $job, 'data' => $this->photo()]], '4 photos');
        $this->refused('service_add_photo', ['_payload' => ['job_id' => $job, 'data' => base64_encode('<?php echo 1;')]], 'could not be read');
        $list = $this->ok('service_photos', ['_job_id' => $job]);
        $this->assertCount(4, $list);
        $this->ok('service_remove_photo', ['_payload' => ['job_id' => $job, 'photo_id' => $list[0]['id']]]);
        $maintain = app(\App\Services\Service\ServiceMaintenance::class);
        $this->mark($job, 'ready');
        $this->ok('service_deliver', ['_payload' => ['job_id' => $job, 'final_price' => 0]]);
        $this->assertSame(0, $maintain->removeOldPhotos());
        $this->travel(8)->days();
        $this->assertSame(3, $maintain->removeOldPhotos());
        $this->assertSame([], \Illuminate\Support\Facades\Storage::disk('local')->allFiles());
        $got = $this->ok('service_get', ['_job_id' => $job]);
        $this->assertSame([[], 4], [$got['photos'], $got['photos_removed']]);
        $this->assertSame('Samsung A12', $got['job']['device']);
    }

    public function test_status_page_shows_the_step_but_nothing_private(): void
    {
        $job = $this->job(['lock_code' => '4821', 'customer_address' => 'Station Road', 'advance' => 500]);
        $token = DB::table('service_jobs')->where('id', $job)->value('track_token');
        auth()->forgetGuards();
        $this->get('/s/'.$token)->assertOk()->assertSee('SV-0001')->assertSee('৳1,000')->assertSee('জমা নেওয়া হয়েছে')
            ->assertDontSee('Karim')->assertDontSee('01711000000')->assertDontSee('Station Road')->assertDontSee('4821')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/s/'.str_repeat('a', 20))->assertNotFound();
        $this->mark($job, 'ready');
        auth()->forgetGuards();
        $this->get('/s/'.$token)->assertSee('ঠিক হয়েছে, নিয়ে যান');
    }

    public function test_pickup_reminder_goes_at_most_twice_and_only_when_switched_on(): void
    {
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['response_code' => 202])]);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-01 12:00', 'Asia/Dhaka'));
        app(\App\Services\Sms\SmsDefaults::class)->createMissing($this->shop->id);
        DB::table('sms_settings')->where('shop_id', $this->shop->id)->update(['is_enabled' => true, 'api_key' => 'k', 'sender_id' => 's']);
        $job = $this->job();
        $this->mark($job, 'ready');
        $run = fn () => app(\App\Services\Service\ServiceMaintenance::class)->remind();
        $this->travel(4)->days();
        $this->assertSame(0, $run(), 'off until the owner switches it on');
        DB::table('sms_automation_rules')->where('shop_id', $this->shop->id)->where('rule_type', 'service_reminder')->update(['is_enabled' => true]);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 23:00', 'Asia/Dhaka'));
        $this->assertSame(0, $run(), 'not at night');
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-06 11:00', 'Asia/Dhaka'));
        $this->assertSame(1, $run());
        $this->assertSame(0, $run());
        $this->travel(8)->days();
        $this->assertSame(1, $run());
        $this->travel(30)->days();
        $this->assertSame(0, $run());
        \Illuminate\Support\Facades\Http::assertSentCount(2);
    }

    public function test_commission_is_optional_and_fixed_at_delivery(): void
    {
        $this->refused('service_commissions', [], 'manager', $this->tech);
        $this->refused('service_set_commission', ['_payload' => ['user_id' => $this->tech->id, 'type' => 'percent', 'value' => 50]], 'manager', $this->tech);
        $deliver = function (): string {
            $job = $this->job(['technician_id' => $this->tech->id]);
            $this->ok('service_add_part', ['_payload' => ['job_id' => $job, 'product_id' => $this->part, 'quantity' => 1]]);
            $this->mark($job, 'ready');
            $this->ok('service_deliver', ['_payload' => ['job_id' => $job, 'final_price' => 1500, 'paid_now' => 1500, 'account_id' => $this->cash->id]]);

            return $job;
        };
        $none = $deliver();
        $this->ok('service_set_commission', ['_payload' => ['user_id' => $this->tech->id, 'type' => 'percent', 'value' => 40]]);
        $with = $deliver();
        $this->ok('service_set_commission', ['_payload' => ['user_id' => $this->tech->id, 'type' => 'none']]);
        $this->assertNull(DB::table('service_jobs')->where('id', $none)->value('commission'));
        $this->assertSame(400.0, (float) DB::table('service_jobs')->where('id', $with)->value('commission'));
        $report = $this->ok('service_report', []);
        $this->assertSame(400.0, (float) $report['totals']['commission']);
    }

    public function test_extra_services_are_cost_only_the_shop_sees_and_reach_the_profit_report(): void
    {
        $job = $this->job(['price' => 1500, 'technician_id' => $this->tech->id]);
        $start = (float) DB::table('accounts')->where('id', $this->cash->id)->value('current_balance');
        $balance = fn () => (float) DB::table('accounts')->where('id', $this->cash->id)->value('current_balance') - $start;
        $this->refused('service_add_extra', ['_payload' => ['job_id' => $job, 'name' => '', 'cost' => 5]], 'what the service is');
        $this->ok('service_add_part', ['_payload' => ['job_id' => $job, 'product_id' => $this->part, 'quantity' => 1]]);
        $this->ok('service_add_advance', ['_payload' => ['job_id' => $job, 'amount' => 1000, 'account_id' => $this->cash->id]]);
        $add = ['job_id' => $job, 'name' => 'Online unlock', 'cost' => 500, 'charge' => 1000, 'account_id' => $this->cash->id, 'client_key' => 'x1'];
        $this->ok('service_add_extra', ['_payload' => $add]);
        $this->ok('service_add_extra', ['_payload' => $add]);
        $this->assertSame(500.0, $balance());
        // The technician adds one too, without touching money.
        $this->ok('service_add_extra', ['_payload' => ['job_id' => $job, 'name' => 'Lathe work', 'cost' => 100, 'charge' => 0]], $this->tech);
        $this->refused('service_add_extra', ['_payload' => ['job_id' => $job, 'name' => 'Y', 'cost' => 1, 'account_id' => $this->cash->id]], '', $this->tech);
        $seen = $this->ok('service_get', ['_job_id' => $job], $this->tech);
        $this->assertArrayNotHasKey('cost', $seen['extras'][0]);
        $this->assertNull($seen['extra_cost']);
        $got = $this->ok('service_get', ['_job_id' => $job]);
        $this->assertSame([600.0, 2], [(float) $got['extra_cost'], count($got['extras'])]);
        $this->assertStringNotContainsString('500', json_encode(array_column($got['events'], 'note')));
        // A mistake is taken off and its money comes back.
        $this->ok('service_add_extra', ['_payload' => ['job_id' => $job, 'name' => 'Wrong', 'cost' => 50, 'account_id' => $this->cash->id]]);
        $wrong = collect($this->ok('service_get', ['_job_id' => $job])['extras'])->firstWhere('name', 'Wrong');
        $this->ok('service_remove_extra', ['_payload' => ['job_id' => $job, 'extra_id' => $wrong['id']]]);
        $this->assertSame(500.0, $balance());
        $this->mark($job, 'ready');
        $this->ok('service_deliver', ['_payload' => ['job_id' => $job, 'final_price' => 1500, 'paid_now' => 500, 'account_id' => $this->cash->id]]);
        $partCost = (float) DB::table('service_job_parts')->where('job_id', $job)->sum('unit_cost');
        $report = $this->ok('service_report', []);
        $this->assertSame(1500.0 - $partCost - 600, (float) $report['totals']['profit']);
        $this->assertSame(600.0, (float) $report['totals']['extra_cost']);
        $item = DB::table('sale_items')->where('sale_id', DB::table('service_jobs')->where('id', $job)->value('sale_id'))->first();
        $this->assertSame([$partCost + 600, 1500.0], [(float) $item->extra_line_cost, (float) $item->total]);
        $this->assertSame(1500.0 - $partCost - 600, (float) $item->profit_amount);
        $this->assertSame(['Lathe work', 'Online unlock'], collect($this->ok('service_extra_names'))->pluck('name')->sort()->values()->all());
    }

    public function test_an_existing_customer_is_found_and_the_job_joins_their_record(): void
    {
        $known = \App\Models\Customer::create(['shop_id' => $this->shop->id, 'name' => 'Abdul Kader', 'phone' => '+880 1855-000111', 'address' => 'College Road']);
        $noPhone = \App\Models\Customer::create(['shop_id' => $this->shop->id, 'name' => 'Old Buyer', 'phone' => '', 'address' => null]);
        $found = $this->ok('service_search_customers', ['_search' => 'road kader']);
        $this->assertSame([$known->id], array_column($found, 'id'));
        $count = DB::table('customers')->count();
        $a = $this->job(['customer_name' => 'Abdul Kader', 'customer_phone' => '01855000111', 'customer_id' => $known->id]);
        $b = $this->job(['customer_name' => 'Old Buyer', 'customer_phone' => '01966000222', 'customer_id' => $noPhone->id]);
        $this->assertSame([$known->id, $noPhone->id], [DB::table('service_jobs')->where('id', $a)->value('customer_id'), DB::table('service_jobs')->where('id', $b)->value('customer_id')]);
        $this->assertSame($count, DB::table('customers')->count());
        $this->assertSame('01966000222', $noPhone->fresh()->phone);
        $this->refused('service_search_customers', ['_search' => ''], '', $this->tech);
    }

    public function test_parts_can_be_browsed_and_found_by_any_word_order(): void
    {
        $name = DB::table('products')->where('id', $this->part)->value('name');
        $all = $this->ok('service_search_parts', ['_search' => '']);
        $this->assertContains($this->part, array_column($all, 'product_id'));
        $reversed = implode(' ', array_reverse(explode(' ', $name)));
        $this->assertSame($this->part, $this->ok('service_search_parts', ['_search' => $reversed], $this->tech)[0]['product_id']);
        DB::table('stock_items')->where('product_id', $this->part)->update(['status' => 'sold']);
        $this->assertSame([], $this->ok('service_search_parts', ['_search' => '']));
        $this->assertSame(0, $this->ok('service_search_parts', ['_search' => $name])[0]['available']);
    }

    public function test_money_spent_on_a_job_that_could_not_be_repaired_shows_as_a_loss(): void
    {
        $job = $this->job(['price' => 800]);
        $this->ok('service_add_extra', ['_payload' => ['job_id' => $job, 'name' => 'Server unlock try', 'cost' => 300, 'charge' => 800, 'account_id' => $this->cash->id]]);
        $this->refused('service_cancel', ['_payload' => ['job_id' => $job, 'note' => 'x']], 'extra service costs');
        $this->mark($job, 'not_repaired', 'server rejected');
        $this->ok('service_deliver', ['_payload' => ['job_id' => $job, 'final_price' => 0, 'paid_now' => 0]]);
        $this->assertSame(-300.0, (float) $this->ok('service_report', [])['totals']['profit']);
    }

    public function test_an_extra_charge_joins_the_agreed_price_only_when_asked(): void
    {
        $job = $this->job(['price' => 0]);
        $price = fn () => (float) DB::table('service_jobs')->where('id', $job)->value('price');
        $this->ok('service_add_extra', ['_payload' => ['job_id' => $job, 'name' => 'A', 'cost' => 500, 'charge' => 1000, 'add_to_price' => true]]);
        $this->ok('service_add_extra', ['_payload' => ['job_id' => $job, 'name' => 'B', 'cost' => 100, 'charge' => 200]]);
        $this->assertSame(1000.0, $price());
    }
}
