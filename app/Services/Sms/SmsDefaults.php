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
        'sale_confirmation' => ['Sale', 'প্রিয় {customer_name}, ইনভয়েস {invoice_no}: মোট {total_amount}৳, জমা {paid_amount}৳, বাকি {due_amount}৳। -{shop_name}'],
        'sale_return' => ['Product Return', 'প্রিয় {customer_name}, ইনভয়েস {invoice_no} পণ্য ফেরত {return_amount}৳, নগদ দেওয়া {refund_amount}৳, মোট বকেয়া {total_due}৳। -{shop_name}'],
        'sale_exchange' => ['Product Exchange', 'প্রিয় {customer_name}, ইনভয়েস {invoice_no} পণ্য বদল: ফেরত {return_amount}৳, নতুন {exchange_amount}৳, মোট বকেয়া {total_due}৳। -{shop_name}'],
        'sale_cancelled' => ['Sale Cancelled', 'প্রিয় {customer_name}, ইনভয়েস {invoice_no} ({total_amount}৳) বাতিল হয়েছে। মোট বকেয়া {total_due}৳। -{shop_name}'],
        'payment_received' => ['Payment Received', 'প্রিয় {customer_name}, {paid_amount}৳ পেয়েছি। মোট বকেয়া {due_amount}৳। ধন্যবাদ। -{shop_name}'],
        'due_reminder' => ['Due Reminder', 'প্রিয় {customer_name}, আপনার বকেয়া {due_amount}৳। দ্রুত পরিশোধের অনুরোধ রইল। -{shop_name}'],
        'installment_reminder' => ['Installment Reminder', 'প্রিয় {customer_name}, কিস্তি {amount}৳ দেওয়ার তারিখ {due_date}। মোট বাকি {due_amount}৳। -{shop_name}'],
        'supplier_payment' => ['Supplier Payment', 'প্রিয় {supplier_name}, আপনাকে {paid_amount}৳ পরিশোধ করা হলো। বর্তমান বাকি {due_amount}৳। -{shop_name}'],
        'ledger_deposit' => ['Amanat Deposit', 'প্রিয় {person_name}, আমানত জমা {amount}৳। {balance} -{shop_name}'],
        'ledger_withdraw' => ['Amanat Returned', 'প্রিয় {person_name}, আমানত ফেরত {amount}৳। {balance} -{shop_name}'],
        'ledger_expense' => ['Spent from Amanat', 'প্রিয় {person_name}, আমানত থেকে খরচ {amount}৳ ({purpose})। {balance} -{shop_name}'],
        'ledger_hawlat_given' => ['Hawlat Given', 'প্রিয় {person_name}, হাওলাত নিলেন {amount}৳। {balance} -{shop_name}'],
        'ledger_hawlat_received' => ['Hawlat Received Back', 'প্রিয় {person_name}, আপনার থেকে {amount}৳ পেয়েছি। {balance} -{shop_name}'],
        'ledger_adjustment' => ['Balance Adjustment', 'প্রিয় {person_name}, হিসাব সমন্বয় {amount}৳। {balance} -{shop_name}'],
        'ledger_due_reminder' => ['Hawlat Reminder', 'প্রিয় {person_name}, আপনার হাওলাত {due_amount}৳ বাকি। পরিশোধের অনুরোধ রইল। -{shop_name}'],
    ];

    /** rule_type => [trigger_days, repeat_days, switched on for a new shop] */
    public const RULES = [
        'sale_confirmation' => [0, 0, false],
        'sale_return' => [0, 0, false],
        'sale_cancelled' => [0, 0, false],
        'payment_received' => [0, 0, false],
        'due_reminder' => [7, 7, false],
        'installment_reminder' => [3, 0, false],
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
