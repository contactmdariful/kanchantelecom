<?php

namespace App\Services\Sms;

use App\Models\Shop;
use App\Models\SmsAutomationRule;
use App\Models\SmsSetting;
use App\Models\SmsTemplate;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Creates a shop's missing SMS rows (settings, templates, automation rules).
 * Existing rows are never changed. The customer-facing texts are in Bangla.
 */
class SmsDefaults
{
    /** template_type => [title shown in the app, Bangla message] */
    public const TEMPLATES = [
        'sale_confirmation' => ['Sale', 'প্রিয় {customer_name}, {shop_name} থেকে {total_amount} টাকার পণ্য কিনেছেন। দিয়েছেন {paid_amount} টাকা, বাকি {due_amount} টাকা।'],
        'sale_return' => ['Product return', 'প্রিয় {customer_name}, {shop_name}-এ {return_amount} টাকার পণ্য ফেরত হয়েছে। টাকা ফেরত {refund_amount}, মোট বকেয়া {total_due} টাকা।'],
        'sale_exchange' => ['Product exchange', 'প্রিয় {customer_name}, {shop_name}-এ পণ্য বদল হয়েছে। ফেরত {return_amount}, নতুন {exchange_amount}, মোট বকেয়া {total_due} টাকা।'],
        'sale_cancelled' => ['Cancelled sale', 'প্রিয় {customer_name}, {shop_name}-এ আপনার {total_amount} টাকার কেনাকাটা বাতিল হয়েছে। মোট বকেয়া {total_due} টাকা।'],
        'payment_received' => ['Payment received', 'প্রিয় {customer_name}, {shop_name} আপনার {paid_amount} টাকা পেয়েছে। মোট বকেয়া {due_amount} টাকা। ধন্যবাদ।'],
        'due_reminder' => ['Due reminder', 'প্রিয় {customer_name}, {shop_name}-এ আপনার {due_amount} টাকা বকেয়া আছে। অনুগ্রহ করে টাকাটি পরিশোধ করুন।'],
        'installment_reminder' => ['Installment reminder', 'প্রিয় {customer_name}, {shop_name}-এ আপনার কিস্তি {amount} টাকা, দেওয়ার তারিখ {due_date}। মোট বাকি {due_amount} টাকা।'],
        'ledger_due_reminder' => ['Hawlat reminder (they owe you)', 'প্রিয় {person_name}, আপনার কাছে {shop_name}-এর হাওলাতের {due_amount} টাকা পাওনা আছে। অনুগ্রহ করে টাকাটি পরিশোধ করুন।'],
        'ledger_balance_payable' => ['Amanat balance (you owe them)', 'প্রিয় {person_name}, {shop_name}-এ আপনার {amount} টাকা আমানত জমা আছে। যেকোনো সময় নিতে পারবেন।'],
        'ledger_deposit' => ['Amanat deposit', 'প্রিয় {person_name}, {shop_name}-এ আপনার {amount} টাকা আমানত জমা হলো। {balance}'],
        'ledger_withdraw' => ['Amanat returned', 'প্রিয় {person_name}, {shop_name} থেকে আমানতের {amount} টাকা ফেরত নিলেন। {balance}'],
        'ledger_expense' => ['Spent from amanat', 'প্রিয় {person_name}, {shop_name}-এ আপনার আমানত থেকে {amount} টাকা খরচ হলো ({purpose})। {balance}'],
        'ledger_hawlat_given' => ['Hawlat given', 'প্রিয় {person_name}, {shop_name} থেকে {amount} টাকা হাওলাত নিলেন। {balance}'],
        'ledger_hawlat_received' => ['Hawlat paid back', 'প্রিয় {person_name}, {shop_name} আপনার থেকে {amount} টাকা ফেরত পেয়েছে। {balance}'],
        'ledger_adjustment' => ['Balance adjustment', 'প্রিয় {person_name}, {shop_name}-এ আপনার হিসাবে {amount} টাকা সমন্বয় হলো। {balance}'],
        'supplier_purchase' => ['Purchase from supplier', 'প্রিয় {supplier_name}, {shop_name} আপনার থেকে {total_amount} টাকার পণ্য কিনেছে। পরিশোধ {paid_amount}, বাকি {due_amount} টাকা।'],
        'supplier_payment' => ['Payment to supplier', 'প্রিয় {supplier_name}, {shop_name} আপনাকে {paid_amount} টাকা পরিশোধ করেছে। {balance}'],
        'supplier_return' => ['Purchase return', 'প্রিয় {supplier_name}, {shop_name} আপনাকে {return_amount} টাকার পণ্য ফেরত দিয়েছে। {balance}'],
        'supplier_due_statement' => ['Supplier balance (you owe them)', 'প্রিয় {supplier_name}, {shop_name}-এর কাছে আপনার {due_amount} টাকা পাওনা আছে।'],
        'supplier_advance_statement' => ['Supplier advance (they owe you)', 'প্রিয় {supplier_name}, আপনার কাছে {shop_name}-এর {due_amount} টাকা অগ্রিম জমা আছে।'],
        'warranty_received' => ['Warranty: product received', 'প্রিয় {customer_name}, {shop_name} আপনার {product_name} ওয়ারেন্টি সার্ভিসের জন্য জমা নিয়েছে। ক্লেইম নং {claim_no}।'],
        'warranty_ready' => ['Warranty: ready to collect', 'প্রিয় {customer_name}, আপনার {product_name} ({claim_no}) সার্ভিস থেকে এসেছে। {shop_name} থেকে নিয়ে যান। {charge}'],
        'service_reminder' => ['Servicing: reminder to collect', 'প্রিয় {customer_name}, আপনার {device} ({job_no}) {shop_name}-এ তৈরি আছে। অনুগ্রহ করে নিয়ে যান।'],
        'service_received' => ['Servicing: phone received', 'প্রিয় {customer_name}, {shop_name} আপনার {device} সার্ভিসিংয়ের জন্য জমা নিয়েছে। জব নং {job_no}, বিল {price} টাকা। ডেলিভারি: {delivery_time}।'],
        'service_ready' => ['Servicing: ready to collect', 'প্রিয় {customer_name}, আপনার {device} ({job_no}) ঠিক হয়েছে। {shop_name} থেকে নিয়ে যান।'],
        'service_not_repaired' => ['Servicing: could not repair', 'প্রিয় {customer_name}, আপনার {device} ({job_no}) মেরামত করা যায়নি। অনুগ্রহ করে {shop_name} থেকে ফোনটি নিয়ে যান।'],
    ];

    /** rule_type => [trigger_days, repeat_days, switched on for a new shop] */
    public const RULES = [
        'sale_confirmation' => [0, 0, false],
        'sale_return' => [0, 0, false],
        'sale_cancelled' => [0, 0, false],
        'payment_received' => [0, 0, false],
        'due_reminder' => [7, 7, false],
        'installment_reminder' => [3, 0, false],
        'warranty' => [0, 0, false],
        'service' => [0, 0, false],
        'service_reminder' => [3, 7, false],
        'purchase' => [0, 0, false],
        'purchase_return' => [0, 0, false],
        // These two were sent without any switch before, so they start on.
        'supplier_payment' => [0, 0, true],
        'ledger' => [0, 0, true],
    ];

    public function ensure(?string $uid): array
    {
        $shopId = Authz::currentShopId($uid);
        if (! $shopId || ! (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $shopId, ['shop_admin', 'manager']))) {
            throw new \RuntimeException('Only a shop admin or manager can set up SMS.');
        }

        // Locking the shop row keeps two screens opening at once from doubling the rows.
        return DB::transaction(function () use ($shopId) {
            Shop::query()->whereKey($shopId)->lockForUpdate()->first();

            return ['created' => $this->createMissing($shopId)];
        });
    }

    public function createMissing(string $shopId): int
    {
        $created = 0;

        if (! SmsSetting::withoutShopScope()->where('shop_id', $shopId)->exists()) {
            SmsSetting::create(['shop_id' => $shopId, 'is_enabled' => false]);
            $created++;
        }

        $have = SmsTemplate::withoutShopScope()->where('shop_id', $shopId)->pluck('template_type')->all();
        foreach (self::TEMPLATES as $type => [$title, $body]) {
            if (! in_array($type, $have, true)) {
                SmsTemplate::create([
                    'shop_id' => $shopId, 'template_type' => $type, 'title' => $title,
                    'body' => $body, 'language' => 'bn', 'is_enabled' => true,
                ]);
                $created++;
            }
        }

        $have = SmsAutomationRule::withoutShopScope()->where('shop_id', $shopId)->pluck('rule_type')->all();
        foreach (self::RULES as $type => [$trigger, $repeat, $on]) {
            if (! in_array($type, $have, true)) {
                SmsAutomationRule::create([
                    'shop_id' => $shopId, 'rule_type' => $type, 'is_enabled' => $on,
                    'trigger_days' => $trigger, 'repeat_days' => $repeat, 'stop_when_paid' => true,
                ]);
                $created++;
            }
        }

        return $created;
    }
}
