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
 * The original database got these from seed migrations; without them the SMS
 * screens have nothing to show or edit. Existing rows are never changed, and
 * everything that sends a message starts switched off.
 */
class SmsDefaults
{
    private const TEMPLATES = [
        'sale_confirmation' => ['Sale Confirmation', 'Dear {customer_name}, you purchased {total_amount} taka. Invoice: {invoice_no}. Paid: {paid_amount}, Due: {due_amount}. Thank you. - %s'],
        'due_reminder' => ['Due Reminder', 'Dear {customer_name}, your due amount is {due_amount} taka. Please pay soon. Invoice: {invoice_no}. - %s'],
        'installment_reminder' => ['Installment Reminder', 'Dear {customer_name}, your installment payment of {amount} taka is due on {due_date}. Please pay on time. - %s'],
        'supplier_payment' => ['Supplier Payment Update', 'Dear {supplier_name}, transaction updated. Total purchase: {total_amount}, Paid: {paid_amount}, Due: {due_amount}. - %s'],
        'payment_received' => ['Payment Received', 'Dear {customer_name}, we received {paid_amount} taka. Remaining due: {due_amount}. Thank you. - %s'],
    ];

    /** rule_type => [trigger_days, repeat_days] */
    private const RULES = [
        'sale_confirmation' => [0, 0],
        'due_reminder' => [7, 7],
        'installment_reminder' => [3, 0],
        'supplier_payment' => [0, 0],
        'payment_received' => [0, 0],
    ];

    public function ensure(?string $uid): array
    {
        $shopId = Authz::currentShopId($uid);
        if (! $shopId || ! (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $shopId, ['shop_admin', 'manager']))) {
            throw new \RuntimeException('Only a shop admin or manager can set up SMS.');
        }

        // Locking the shop row keeps two screens opening at once from doubling the rows.
        return DB::transaction(function () use ($shopId) {
            $shop = Shop::query()->whereKey($shopId)->lockForUpdate()->first();

            return ['created' => $this->createMissing($shopId, (string) ($shop?->name ?? ''))];
        });
    }

    private function createMissing(string $shopId, string $name): int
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
                    'body' => rtrim(sprintf($body, $name), ' -'), 'language' => 'en', 'is_enabled' => true,
                ]);
                $created++;
            }
        }

        $have = SmsAutomationRule::withoutShopScope()->where('shop_id', $shopId)->pluck('rule_type')->all();
        foreach (self::RULES as $type => [$trigger, $repeat]) {
            if (! in_array($type, $have, true)) {
                SmsAutomationRule::create([
                    'shop_id' => $shopId, 'rule_type' => $type, 'is_enabled' => false,
                    'trigger_days' => $trigger, 'repeat_days' => $repeat, 'stop_when_paid' => true,
                ]);
                $created++;
            }
        }

        return $created;
    }
}
