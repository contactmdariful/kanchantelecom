<?php

namespace App\Services\Sms;

use App\Models\Due;
use App\Models\Installment;
use App\Models\SmsAutomationRule;
use App\Models\SmsLog;
use App\Services\Authz;
use Carbon\Carbon;

/**
 * Port of the `sms-reminder-cron` edge function ("Run Now" on the SMS
 * automation screen): sends due and installment reminders that the enabled
 * rules ask for, for the caller's current shop.
 */
class SmsReminderService
{
    public function __construct(private SmsEvents $events) {}

    /** @return array{0:int,1:array} [status, body] */
    public function run(?string $uid): array
    {
        $shopId = Authz::currentShopId($uid);
        if (! $uid || ! $shopId || ! (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $shopId, ['shop_admin', 'manager']))) {
            return [401, ['ok' => false, 'error' => 'unauthorized']];
        }

        return [200, $this->runFor($shopId, $uid)];
    }

    /** The caller has already been checked. */
    public function runFor(string $shopId, string $uid): array
    {
        if (! $this->events->shopOn($shopId)) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'sms_disabled', 'processed' => 0, 'sent' => 0];
        }

        $rules = SmsAutomationRule::withoutShopScope()->where('shop_id', $shopId)->where('is_enabled', true)->get()->keyBy('rule_type');
        $due = ['processed' => 0, 'sent' => 0];
        $installment = ['processed' => 0, 'sent' => 0];

        if ($rule = $rules->get('due_reminder')) {
            $rows = Due::with(['customer', 'sale'])->where('shop_id', $shopId)
                ->where('remaining_amount', '>', 0)->where('status', '!=', 'paid')->get()
                ->filter(fn ($d) => $d->customer?->phone && ! $this->saleIsVoid($d->sale)
                    && $this->daysSince($d->created_at) >= $rule->trigger_days);

            // One message per customer with the total, not one per invoice.
            foreach ($rows->groupBy('customer_id') as $customerId => $dues) {
                $this->remind($uid, $rule, 'due_reminder', (string) $customerId, $dues->pluck('id')->all(), $dues->first()->customer, [
                    'due_amount' => $this->events->money($dues->sum(fn ($d) => (float) $d->remaining_amount)),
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
                $next = $this->events->nextInstallmentDate($i);
                // Within trigger_days before the next date, or already overdue.
                if (today()->diffInDays($next, false) > $rule->trigger_days) {
                    continue;
                }
                $this->remind($uid, $rule, 'installment_reminder', $i->id, [], $i->customer, [
                    'amount' => $this->events->money(min((float) $i->monthly_amount, (float) $i->remaining_amount)),
                    'due_amount' => $this->events->money($i->remaining_amount),
                    'due_date' => $next->format('d/m/Y'),
                    'invoice_no' => $i->sale?->business_invoice_no ?: ($i->sale?->invoice_no ?? ''),
                ], $installment);
            }
        }

        return [
            'ok' => true,
            'processed' => $due['processed'] + $installment['processed'],
            'sent' => $due['sent'] + $installment['sent'],
            'due' => $due,
            'installment' => $installment,
        ];
    }

    /** $alsoIds: older logs were kept per invoice, so those count as "already reminded" too. */
    private function remind(string $uid, SmsAutomationRule $rule, string $type, string $id, array $alsoIds, $customer, array $variables, array &$count): void
    {
        $last = SmsLog::where('related_module', $type)->whereIn('related_id', array_merge([$id], $alsoIds))
            ->where('status', 'sent')->orderByDesc('created_at')->first();
        if ($last && ($rule->repeat_days <= 0 || $this->daysSince($last->created_at) < $rule->repeat_days)) {
            return;
        }

        $count['processed']++;
        $result = $this->events->send($rule->shop_id, $uid, $type, $customer->phone, $customer->name,
            $variables + ['customer_name' => $customer->name], $type, $id,
            // A repeat the rule allows must get past the duplicate guard.
            (bool) $last);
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
}
