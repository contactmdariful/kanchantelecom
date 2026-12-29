<?php

use App\Services\Sms\SmsDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SMS moves to the owner's panel. A gateway key that was typed inside a shop
 * becomes the owner's account when that is what is delivering today, so
 * messages keep going out. Standard texts that nobody rewrote get the clearer
 * wording, and each shop gets the new messages with their switches off.
 */
return new class extends Migration
{
    /** The previous standard texts; anything else was written by someone and stays. */
    private const OLD = [
        'sale_confirmation' => 'প্রিয় {customer_name}, ইনভয়েস {invoice_no}: মোট {total_amount}৳, জমা {paid_amount}৳, বাকি {due_amount}৳। -{shop_name}',
        'sale_return' => 'প্রিয় {customer_name}, ইনভয়েস {invoice_no} পণ্য ফেরত {return_amount}৳, নগদ দেওয়া {refund_amount}৳, মোট বকেয়া {total_due}৳। -{shop_name}',
        'sale_exchange' => 'প্রিয় {customer_name}, ইনভয়েস {invoice_no} পণ্য বদল: ফেরত {return_amount}৳, নতুন {exchange_amount}৳, মোট বকেয়া {total_due}৳। -{shop_name}',
        'sale_cancelled' => 'প্রিয় {customer_name}, ইনভয়েস {invoice_no} ({total_amount}৳) বাতিল হয়েছে। মোট বকেয়া {total_due}৳। -{shop_name}',
        'payment_received' => 'প্রিয় {customer_name}, {paid_amount}৳ পেয়েছি। মোট বকেয়া {due_amount}৳। ধন্যবাদ। -{shop_name}',
        'due_reminder' => 'প্রিয় {customer_name}, আপনার বকেয়া {due_amount}৳। দ্রুত পরিশোধের অনুরোধ রইল। -{shop_name}',
        'installment_reminder' => 'প্রিয় {customer_name}, কিস্তি {amount}৳ দেওয়ার তারিখ {due_date}। মোট বাকি {due_amount}৳। -{shop_name}',
        'supplier_payment' => 'প্রিয় {supplier_name}, আপনাকে {paid_amount}৳ পরিশোধ করা হলো। বর্তমান বাকি {due_amount}৳। -{shop_name}',
        'ledger_deposit' => 'প্রিয় {person_name}, আমানত জমা {amount}৳। {balance} -{shop_name}',
        'ledger_withdraw' => 'প্রিয় {person_name}, আমানত ফেরত {amount}৳। {balance} -{shop_name}',
        'ledger_expense' => 'প্রিয় {person_name}, আমানত থেকে খরচ {amount}৳ ({purpose})। {balance} -{shop_name}',
        'ledger_hawlat_given' => 'প্রিয় {person_name}, হাওলাত নিলেন {amount}৳। {balance} -{shop_name}',
        'ledger_hawlat_received' => 'প্রিয় {person_name}, আপনার থেকে {amount}৳ পেয়েছি। {balance} -{shop_name}',
        'ledger_adjustment' => 'প্রিয় {person_name}, হিসাব সমন্বয় {amount}৳। {balance} -{shop_name}',
        'ledger_due_reminder' => 'প্রিয় {person_name}, আপনার হাওলাত {due_amount}৳ বাকি। পরিশোধের অনুরোধ রইল। -{shop_name}',
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('sms_settings', 'display_name')) {
            Schema::table('sms_settings', fn (Blueprint $t) => $t->string('display_name', 60)->nullable());
        }

        $this->adoptShopAccount();

        foreach (self::OLD as $type => $old) {
            DB::table('sms_templates')->where('template_type', $type)->get(['id', 'body'])
                ->filter(fn ($row) => trim((string) $row->body) === $old)
                ->each(fn ($row) => DB::table('sms_templates')->where('id', $row->id)->update([
                    'title' => SmsDefaults::TEMPLATES[$type][0], 'body' => SmsDefaults::TEMPLATES[$type][1], 'updated_at' => now(),
                ]));
        }

        foreach (DB::table('sms_settings')->distinct()->pluck('shop_id')->filter() as $shopId) {
            app(SmsDefaults::class)->createMissing($shopId);
        }

        // The owner asked for messages to carry the Bangla name; it can be changed in the panel.
        foreach (DB::table('shops')->get(['id', 'name']) as $shop) {
            if (preg_match('/^kanchan\s*telecom$/i', trim((string) $shop->name))) {
                DB::table('sms_settings')->where('shop_id', $shop->id)->whereNull('display_name')->update(['display_name' => 'কাঞ্চন টেলিকম']);
            }
        }
    }

    /**
     * Until now a shop's own key was used before the owner's. So a shop key that
     * has delivered lately is the working account; with no owner account set up,
     * any shop key is better than none.
     */
    private function adoptShopAccount(): void
    {
        $own = DB::table('sms_settings')->whereNotNull('api_key')->where('api_key', '!=', '')
            ->whereNotNull('sender_id')->where('sender_id', '!=', '')
            ->orderByDesc('is_enabled')->orderByDesc('updated_at')->get();
        if ($own->isEmpty()) {
            return;
        }

        $org = DB::table('organization_settings')->where('id', 1)->first();
        $ready = $org && $org->sms_enabled && $org->sms_api_key && $org->sms_sender_id;

        $recent = now()->subDays(14);
        $working = $own->filter(function ($s) use ($recent) {
            $last = DB::table('sms_logs')->where('shop_id', $s->shop_id)->where('status', 'sent')->max('sent_at');

            return $s->is_enabled && $last && $last >= $recent && (! $s->updated_at || $last >= $s->updated_at);
        })->first();

        $pick = $working ?? ($ready ? null : $own->first());
        if (! $pick) {
            return;
        }

        DB::table('organization_settings')->updateOrInsert(['id' => 1], [
            'sms_enabled' => true,
            'sms_api_key' => Crypt::encryptString(trim($pick->api_key)),
            'sms_sender_id' => trim($pick->sender_id),
            'sms_api_url' => $pick->api_base_url ?: null,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Settings and messages stay as they are.
    }
};
