<?php

namespace App\Services\Service;

use App\Services\Sms\SmsEvents;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The work that has to happen on its own: remove old device photos and remind
 * customers who have not collected a finished device.
 */
class ServiceMaintenance
{
    /** Photos stay this long after a job is closed. */
    public const PHOTO_DAYS = 7;

    public const MAX_REMINDERS = 2;

    public function run(): array
    {
        return ['photos' => $this->removeOldPhotos(), 'reminders' => $this->remind()];
    }

    public function removeOldPhotos(): int
    {
        $old = DB::table('service_job_photos as p')->join('service_jobs as j', 'j.id', '=', 'p.job_id')
            ->whereNull('p.deleted_at')->whereIn('j.status', ServiceJobService::CLOSED)
            ->where('j.closed_at', '<', Carbon::now('Asia/Dhaka')->subDays(self::PHOTO_DAYS)->format('Y-m-d H:i:s'))
            ->limit(200)->get(['p.id', 'p.path']);
        foreach ($old as $photo) {
            Storage::disk('local')->delete($photo->path);
            DB::table('service_job_photos')->where('id', $photo->id)->update(['deleted_at' => Carbon::now('Asia/Dhaka')->format('Y-m-d H:i:s')]);
        }

        return $old->count();
    }

    public function remind(): int
    {
        $now = Carbon::now('Asia/Dhaka');
        // Nobody gets a text at night.
        if ($now->hour < 10 || $now->hour >= 19) {
            return 0;
        }
        $sms = app(SmsEvents::class);
        $sent = 0;

        foreach (DB::table('shops')->where('status', 'active')->pluck('id') as $shopId) {
            if (! app(ServiceJobService::class)->isEnabled($shopId) || ! $sms->shopOn($shopId) || ! $sms->eventOn($shopId, 'service_reminder')) {
                continue;
            }
            $rule = DB::table('sms_automation_rules')->where('shop_id', $shopId)->where('rule_type', 'service_reminder')->first();
            $first = max(1, (int) ($rule->trigger_days ?? 3));
            $repeat = max(1, (int) ($rule->repeat_days ?? 7));
            $before = fn (int $days) => $now->copy()->subDays($days)->format('Y-m-d H:i:s');

            $jobs = DB::table('service_jobs')->where('shop_id', $shopId)->whereIn('status', ['ready', 'not_repaired'])
                ->where('reminder_count', '<', self::MAX_REMINDERS)->whereNotNull('ready_at')
                ->where(fn ($w) => $w
                    ->where(fn ($a) => $a->whereNull('reminded_at')->where('ready_at', '<=', $before($first)))
                    ->orWhere('reminded_at', '<=', $before($repeat)))
                // Not while the day the customer named is still to come.
                ->where(fn ($w) => $w->whereNull('pickup_on')->orWhere('pickup_on', '<', $now->toDateString()))
                ->orderBy('ready_at')->limit(30)->get();

            foreach ($jobs as $job) {
                // Claimed first, so two requests cannot send the same reminder.
                $mine = DB::table('service_jobs')->where('id', $job->id)->where('reminder_count', $job->reminder_count)
                    ->update(['reminder_count' => $job->reminder_count + 1, 'reminded_at' => $now->format('Y-m-d H:i:s')]);
                if (! $mine) {
                    continue;
                }
                $result = $sms->servicing($job->id, 'service_reminder', null);
                if ($result['ok'] ?? false) {
                    $sent++;
                    DB::table('service_job_events')->insert([
                        'id' => (string) Str::uuid(), 'shop_id' => $shopId, 'job_id' => $job->id, 'type' => 'reminder',
                        'created_at' => $now->format('Y-m-d H:i:s'),
                        'seq' => (int) DB::table('service_job_events')->where('job_id', $job->id)->max('seq') + 1,
                    ]);
                }
            }
        }

        return $sent;
    }
}
