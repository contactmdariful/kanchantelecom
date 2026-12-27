<?php

namespace App\Services\Sms;

use App\Models\Due;
use App\Models\Installment;
use App\Models\SmsAutomationRule;
use App\Models\SmsLog;
use App\Models\SmsSetting;
use App\Services\Authz;
use Carbon\Carbon;

/**
 * Port of the `sms-reminder-cron` edge function ("Run Now" on the SMS
 * automation screen): sends due and installment reminders that the enabled
 * rules ask for, for the caller's current shop.
 */
class SmsReminderService
{
    public function __construct(private SendSmsService $sms) {}

    /** @return array{0:int,1:array} [status, body] */
    public function run(?string $uid): array
    {
        $shopId = Authz::currentShopId($uid);
        if (! $uid || ! $shopId || ! (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $shopId, ['shop_admin', 'manager']))) {
            return [401, ['ok' => false, 'error' => 'unauthorized']];
        }

        if (! SmsSetting::where('shop_id', $shopId)->value('is_enabled')) {
            return [200, ['ok' => true, 'skipped' => true, 'reason' => 'sms_disabled', 'processed' => 0]];
        }

        $rules = SmsAutomationRule::where('shop_id', $shopId)->where('is_enabled', true)->get()->keyBy('rule_type');
        $due = ['processed' => 0, 'sent' => 0];
        $installment = ['processed' => 0, 'sent' => 0];

        if ($rule = $rules->get('due_reminder')) {
            $rows = Due::with(['customer', 'sale'])->where('shop_id', $shopId)
                ->where('remaining_amount', '>', 0)->where('status', '!=', 'paid')->get();
            foreach ($rows as $d) {
                if (! $d->customer?->phone || $this->saleIsVoid($d->sale)) {
                    continue;
                }
                if ($this->daysSince($d->created_at) < $rule->trigger_days) {
                    continue;
                }
                $this->remind($uid, $rule, 'due_reminder', $d, $d->sale, [
                    'due_amount' => $this->money($d->remaining_amount),
                    'remaining_amount' => $this->money($d->remaining_amount),
                    'total_amount' => $this->money($d->total_amount),
                ], $due);
            }
        }

        if ($rule = $rules->get('installment_reminder')) {
            app(\App\Services\Finance\InstallmentService::class)->sync($shopId);
            $rows = Installment::with(['customer', 'sale'])->where('shop_id', $shopId)
                ->where('status', 'active')->where('remaining_amount', '>', 0)->get();
            foreach ($rows as $i) {
                if (! $i->customer?->phone || $this->saleIsVoid($i->sale)) {
                    continue;
                }
                // Installments covered so far, from what has been paid off the invoice.
                $paid = (float) $i->monthly_amount > 0
                    ? (int) floor(((float) $i->total_amount - (float) $i->remaining_amount) / (float) $i->monthly_amount + 0.0001)
                    : 0;
                if ($paid >= (int) $i->installment_count) {
                    continue;
                }
                $next = Carbon::parse($i->start_date)->startOfDay()->addMonths($paid + 1);
                // Within trigger_days before the next date, or already overdue.
                if (today()->diffInDays($next, false) > $rule->trigger_days) {
                    continue;
                }
                $this->remind($uid, $rule, 'installment_reminder', $i, $i->sale, [
                    'amount' => $this->money($i->monthly_amount),
                    'monthly_amount' => $this->money($i->monthly_amount),
                    'due_amount' => $this->money($i->remaining_amount),
                    'remaining_amount' => $this->money($i->remaining_amount),
                    'due_date' => $next->format('Y-m-d'),
                ], $installment);
            }
        }

        return [200, [
            'ok' => true,
            'processed' => $due['processed'] + $installment['processed'],
            'due' => $due,
            'installment' => $installment,
        ]];
    }

    private function remind(string $uid, SmsAutomationRule $rule, string $type, $row, $sale, array $variables, array &$count): void
    {
        $last = SmsLog::where('related_module', $type)->where('related_id', $row->id)
            ->where('status', 'sent')->orderByDesc('created_at')->first();
        if ($last && ($rule->repeat_days <= 0 || $this->daysSince($last->created_at) < $rule->repeat_days)) {
            return;
        }

        $count['processed']++;
        [, $result] = $this->sms->send($uid, [
            'recipient_phone' => $row->customer->phone,
            'recipient_name' => $row->customer->name,
            'template_type' => $type,
            'variables' => $variables + [
                'customer_name' => $row->customer->name,
                'invoice_no' => $sale?->business_invoice_no ?: ($sale?->invoice_no ?? ''),
            ],
            'related_module' => $type,
            'related_id' => $row->id,
            // A repeat the rule allows must get past send-sms's duplicate guard.
            'force' => (bool) $last,
        ]);
        if (($result['status'] ?? null) === 'sent') {
            $count['sent']++;
        }
    }

    private function saleIsVoid($sale): bool
    {
        return $sale && in_array($sale->status, ['cancelled', 'draft'], true);
    }

    private function daysSince($date): int
    {
        return (int) Carbon::parse($date)->setTimezone(config('app.timezone'))->startOfDay()->diffInDays(today());
    }

    private function money($value): string
    {
        $n = (float) $value;

        return number_format($n, $n == floor($n) ? 0 : 2);
    }
}
