<?php

namespace App\Http\Controllers;

use App\Services\Service\ServiceJobService;
use App\Services\Sms\SmsEvents;
use Illuminate\Support\Facades\DB;

/**
 * The page a customer reaches from the QR code on their slip. It needs no
 * login, so it shows only what is already printed on that slip plus the
 * current step: no name, phone, address, lock code, photos, parts or cost.
 */
class ServiceStatusController extends Controller
{
    public function __invoke(string $token)
    {
        $job = DB::table('service_jobs')->where('track_token', $token)->first();
        abort_unless($job, 404);

        $closed = in_array($job->status, ServiceJobService::CLOSED, true);
        $advance = $closed ? (float) $job->advance_total : (float) DB::table('transactions')->where('reference_id', $job->id)
            ->whereIn('reference_type', ['service_advance', 'service_advance_refund'])->where('status', 'active')
            ->selectRaw("coalesce(sum(case when type = 'credit' then amount else -amount end), 0) as total")->value('total');
        $settings = DB::table('shop_settings')->where('shop_id', $job->shop_id)->first();

        return response()->view('service-status', [
            'job' => $job,
            'closed' => $closed,
            'advance' => $advance,
            'shop' => app(SmsEvents::class)->shopName($job->shop_id),
            'phones' => array_values(array_filter([$settings->contact_phone_1 ?? null, $settings->contact_phone_2 ?? null])),
            'address' => trim(implode(', ', array_filter([$settings->address_line1 ?? null, $settings->address_line2 ?? null]))),
        ])->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
