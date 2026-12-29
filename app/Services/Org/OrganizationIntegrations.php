<?php

namespace App\Services\Org;

use App\Models\Shop;
use App\Models\SmsAutomationRule;
use App\Models\SmsSetting;
use App\Models\SmsTemplate;
use App\Services\Authz;
use App\Services\Sms\SmsDefaults;
use App\Services\Sms\SmsEvents;
use App\Services\Sms\SmsReminderService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * The owner's SMS (BulkSMSBD) and email (SMTP) setup, used by every shop.
 * Secrets go in and never come back out: screens only learn whether one is
 * saved. A shop sends SMS only while its own switch is on.
 */
class OrganizationIntegrations
{
    public const SMS_URL = 'https://bulksmsbd.net/api/smsapi';

    /** BulkSMSBD's documented result codes. */
    private const SMS_CODES = [
        '1001' => 'Invalid number', '1002' => 'Sender ID is wrong or disabled', '1003' => 'A required field is missing',
        '1005' => 'Internal gateway error', '1006' => 'Balance validity not available', '1007' => 'Insufficient balance',
        '1011' => 'API key / user not found', '1012' => 'Masking SMS must be written in Bangla',
        '1013' => 'Sender ID has no gateway for this API key', '1018' => 'The SMS account is disabled',
        '1031' => 'The SMS account is not verified', '1032' => 'This server\'s IP address is not whitelisted at BulkSMSBD',
    ];

    public function __construct(private OrganizationMailer $mailer) {}

    public static function describeSmsError(mixed $code): ?string
    {
        return $code === null ? null : (self::SMS_CODES[(string) $code] ?? null);
    }

    /**
     * The account a shop's messages go through: the owner's. A key once typed
     * inside a shop is only a fallback while the owner's account is not set up.
     *
     * @return array{key:string,sender:string,url:string}|null
     */
    public static function gatewayFor(?SmsSetting $shop): ?array
    {
        return self::smsGateway()
            ?? ($shop?->api_key && $shop->sender_id
                ? ['key' => $shop->api_key, 'sender' => $shop->sender_id, 'url' => $shop->api_base_url ?: self::SMS_URL]
                : null);
    }

    /** @return array{key:string,sender:string,url:string}|null */
    public static function smsGateway(): ?array
    {
        $s = OrganizationMailer::settings();
        if (! $s || ! $s->sms_enabled || ! $s->sms_api_key || ! $s->sms_sender_id) {
            return null;
        }

        return ['key' => Crypt::decryptString($s->sms_api_key), 'sender' => $s->sms_sender_id, 'url' => $s->sms_api_url ?: self::SMS_URL];
    }

    public function get(?string $uid): array
    {
        $this->ownerOnly($uid);
        $s = OrganizationMailer::settings();
        $key = $s?->sms_api_key ? Crypt::decryptString($s->sms_api_key) : '';

        $sms = SmsSetting::withoutShopScope()->orderByDesc('created_at')->get()->keyBy('shop_id');

        $rules = SmsAutomationRule::withoutShopScope()->get(['shop_id', 'rule_type', 'is_enabled', 'trigger_days', 'repeat_days'])->groupBy('shop_id');

        return [
            'events' => SmsEvents::EVENTS,
            'sms' => [
                'enabled' => (bool) ($s->sms_enabled ?? false),
                'sender_id' => $s->sms_sender_id ?? '',
                'api_url' => $s->sms_api_url ?? '',
                'api_key_hint' => $key !== '' ? '••••'.substr($key, -4) : '',
            ],
            'email' => [
                'enabled' => (bool) ($s->smtp_enabled ?? false),
                'host' => $s->smtp_host ?? '',
                'port' => $s->smtp_port ?? 587,
                'encryption' => $s->smtp_encryption ?? 'tls',
                'username' => $s->smtp_username ?? '',
                'has_password' => (bool) ($s->smtp_password ?? false),
                'from_address' => $s->mail_from_address ?? '',
                'from_name' => $s->mail_from_name ?? '',
            ],
            'shops' => Shop::query()->where('status', 'active')->orderBy('name')->get(['id', 'name'])
                ->map(fn ($shop) => [
                    'id' => $shop->id,
                    'name' => $shop->name,
                    'sms_on' => (bool) $sms->get($shop->id)?->is_enabled,
                    'sms_name' => (string) $sms->get($shop->id)?->display_name,
                    'sms_name_default' => app(SmsEvents::class)->shopName($shop->id),
                    'events' => collect(SmsEvents::EVENTS)->map(fn ($label, $event) => (bool) (
                        $rules->get($shop->id)?->firstWhere('rule_type', $event)?->is_enabled
                        ?? SmsDefaults::RULES[$event][2]))->all(),
                    'reminders' => collect(['due_reminder', 'installment_reminder', 'service_reminder'])->mapWithKeys(function ($type) use ($rules, $shop) {
                        $rule = $rules->get($shop->id)?->firstWhere('rule_type', $type);

                        return [$type => [
                            'trigger_days' => (int) ($rule->trigger_days ?? SmsDefaults::RULES[$type][0]),
                            'repeat_days' => (int) ($rule->repeat_days ?? SmsDefaults::RULES[$type][1]),
                        ]];
                    })->all(),
                ])->all(),
        ];
    }

    public function save(?string $uid, array $payload): array
    {
        $this->ownerOnly($uid);
        $values = [];

        if (isset($payload['sms'])) {
            $p = (array) $payload['sms'];
            $url = trim((string) ($p['api_url'] ?? ''));
            if ($url !== '' && ! preg_match('#^https?://[^\s]+$#i', $url)) {
                throw new \RuntimeException('The SMS API address must start with https://');
            }
            $values += [
                'sms_enabled' => (bool) ($p['enabled'] ?? false),
                'sms_sender_id' => trim((string) ($p['sender_id'] ?? '')) ?: null,
                'sms_api_url' => $url ?: null,
            ];
            // Left empty, the saved key stays.
            if (trim((string) ($p['api_key'] ?? '')) !== '') {
                $values['sms_api_key'] = Crypt::encryptString(trim($p['api_key']));
            }
        }

        if (isset($payload['email'])) {
            $p = (array) $payload['email'];
            $from = trim((string) ($p['from_address'] ?? ''));
            if ($from !== '' && ! filter_var($from, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('Enter a valid "From" email address.');
            }
            $port = (int) ($p['port'] ?? 0);
            $encryption = in_array($p['encryption'] ?? '', ['tls', 'ssl', 'none'], true) ? $p['encryption'] : 'tls';
            $enabled = (bool) ($p['enabled'] ?? false);
            if ($enabled && (trim((string) ($p['host'] ?? '')) === '' || $port < 1 || $port > 65535 || $from === '')) {
                throw new \RuntimeException('To switch email on, fill in the server, port and "From" address.');
            }
            $values += [
                'smtp_enabled' => $enabled,
                'smtp_host' => trim((string) ($p['host'] ?? '')) ?: null,
                'smtp_port' => $port ?: null,
                'smtp_encryption' => $encryption,
                'smtp_username' => trim((string) ($p['username'] ?? '')) ?: null,
                'mail_from_address' => $from ?: null,
                'mail_from_name' => trim((string) ($p['from_name'] ?? '')) ?: null,
            ];
            if ((string) ($p['password'] ?? '') !== '') {
                $values['smtp_password'] = Crypt::encryptString((string) $p['password']);
            }
        }

        if (app()->bound('request') && request()->getHost()) {
            $values['site_url'] = request()->getSchemeAndHttpHost();
        }

        DB::table('organization_settings')->updateOrInsert(['id' => 1], $values + ['updated_by' => $uid, 'updated_at' => now()]);

        return ['ok' => true];
    }

    public function setShopSms(?string $uid, string $shopId, bool $on): array
    {
        $this->ownerOnly($uid);
        $shop = Shop::query()->where('id', $shopId)->where('status', 'active')->first();
        if (! $shop) {
            throw new \RuntimeException('Shop not found.');
        }

        DB::transaction(function () use ($shopId, $on) {
            Shop::query()->whereKey($shopId)->lockForUpdate()->first();
            app(SmsDefaults::class)->createMissing($shopId);
            SmsSetting::withoutShopScope()->where('shop_id', $shopId)->update(['is_enabled' => $on]);
        });

        return ['ok' => true];
    }

    public function setShopSmsEvent(?string $uid, string $shopId, string $event, bool $on): array
    {
        $this->ownerOnly($uid);
        if (! isset(SmsEvents::EVENTS[$event])) {
            throw new \RuntimeException('Unknown message type.');
        }
        if (! Shop::query()->where('id', $shopId)->where('status', 'active')->exists()) {
            throw new \RuntimeException('Shop not found.');
        }

        DB::transaction(function () use ($shopId, $event, $on) {
            Shop::query()->whereKey($shopId)->lockForUpdate()->first();
            app(SmsDefaults::class)->createMissing($shopId);
            SmsAutomationRule::withoutShopScope()->where('shop_id', $shopId)->where('rule_type', $event)
                ->update(['is_enabled' => $on]);
        });

        return ['ok' => true];
    }

    /** The shop name used in messages, and how reminders are timed. */
    public function saveShopSms(?string $uid, string $shopId, array $in): array
    {
        $this->shopForOwner($uid, $shopId);

        DB::transaction(function () use ($shopId, $in) {
            Shop::query()->whereKey($shopId)->lockForUpdate()->first();
            app(SmsDefaults::class)->createMissing($shopId);
            if (array_key_exists('sms_name', $in)) {
                SmsSetting::withoutShopScope()->where('shop_id', $shopId)
                    ->update(['display_name' => mb_substr(trim((string) $in['sms_name']), 0, 60) ?: null]);
            }
            foreach (['due_reminder', 'installment_reminder', 'service_reminder'] as $type) {
                if (! isset($in[$type])) {
                    continue;
                }
                $days = fn (string $k) => max(0, min(365, (int) ($in[$type][$k] ?? 0)));
                SmsAutomationRule::withoutShopScope()->where('shop_id', $shopId)->where('rule_type', $type)
                    ->update(['trigger_days' => $days('trigger_days'), 'repeat_days' => $days('repeat_days')]);
            }
        });

        return ['ok' => true];
    }

    /** Every message text of a shop, with the standard wording beside it. */
    public function templates(?string $uid, string $shopId): array
    {
        $this->shopForOwner($uid, $shopId);
        $rows = SmsTemplate::withoutShopScope()->where('shop_id', $shopId)->orderBy('updated_at')->get()->keyBy('template_type');

        return collect(SmsDefaults::TEMPLATES)->map(function (array $default, string $type) use ($rows) {
            preg_match_all('/\{(\w+)\}/', $default[1], $vars);

            return [
                'type' => $type,
                'title' => $default[0],
                'body' => $rows->get($type)->body ?? $default[1],
                'default_body' => $default[1],
                'variables' => array_values(array_unique($vars[1])),
                'enabled' => (bool) ($rows->get($type)->is_enabled ?? true),
            ];
        })->values()->all();
    }

    public function saveTemplate(?string $uid, string $shopId, string $type, string $body, bool $enabled, bool $allShops): array
    {
        $this->shopForOwner($uid, $shopId);
        $body = trim($body);
        if (! isset(SmsDefaults::TEMPLATES[$type])) {
            throw new \RuntimeException('Unknown message type.');
        }
        if ($body === '' || mb_strlen($body) > 500) {
            throw new \RuntimeException('Write a message of up to 500 characters.');
        }

        $shops = $allShops ? Shop::query()->where('status', 'active')->pluck('id')->all() : [$shopId];
        DB::transaction(function () use ($shops, $type, $body, $enabled) {
            foreach ($shops as $id) {
                Shop::query()->whereKey($id)->lockForUpdate()->first();
                app(SmsDefaults::class)->createMissing($id);
                SmsTemplate::withoutShopScope()->where('shop_id', $id)->where('template_type', $type)
                    ->update(['body' => $body, 'is_enabled' => $enabled, 'updated_at' => now()]);
            }
        });

        return ['ok' => true, 'shops' => count($shops)];
    }

    /** Sends the due and installment reminders a shop's switches ask for. */
    public function runReminders(?string $uid, string $shopId): array
    {
        $this->shopForOwner($uid, $shopId);

        return app(SmsReminderService::class)->runFor($shopId, $uid);
    }

    public function testSms(?string $uid, string $phone): array
    {
        $this->ownerOnly($uid);
        $gateway = self::smsGateway();
        if (! $gateway) {
            throw new \RuntimeException('Save the API key and sender ID and switch SMS on first.');
        }
        $digits = preg_replace('/\D/', '', $phone);
        if (strlen($digits) === 11 && str_starts_with($digits, '01')) {
            $digits = '88'.$digits;
        }
        if (! preg_match('/^8801\d{9}$/', $digits)) {
            throw new \RuntimeException('Enter a Bangladeshi mobile number, e.g. 01XXXXXXXXX.');
        }

        $response = $this->gatewayPost($gateway['url'], [
            'api_key' => $gateway['key'], 'type' => 'unicode', 'number' => $digits,
            'senderid' => $gateway['sender'], 'message' => 'টেস্ট এসএমএস: আপনার শপ সিস্টেম থেকে বাংলা মেসেজ যাচ্ছে।',
        ]);
        $code = $response->json('response_code') ?? $response->json('code');
        if (! $response->successful() || (string) $code !== '202') {
            throw new \RuntimeException('The gateway did not accept it: '
                .(self::describeSmsError($code) ?? $response->json('error_message') ?? mb_substr(trim($response->body()), 0, 200)));
        }

        return ['ok' => true];
    }

    public function smsBalance(?string $uid): array
    {
        $this->ownerOnly($uid);
        $gateway = self::smsGateway();
        if (! $gateway) {
            throw new \RuntimeException('Save the API key and sender ID and switch SMS on first.');
        }
        $url = preg_replace('#/smsapi(many)?/?$#', '/getBalanceApi', $gateway['url']);
        $response = $this->gatewayPost($url, ['api_key' => $gateway['key']]);
        $balance = $response->json('balance');
        if (! $response->successful() || $balance === null) {
            throw new \RuntimeException('Could not read the balance: '
                .(self::describeSmsError($response->json('response_code')) ?? mb_substr(trim($response->body()), 0, 200)));
        }

        return ['balance' => (string) $balance];
    }

    public function testEmail(?string $uid, string $to): array
    {
        $this->ownerOnly($uid);
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Enter a valid email address to send the test to.');
        }
        try {
            $this->mailer->send($to, 'Test email', 'This is a test email from your shop system. Email is working.');
        } catch (\Throwable $e) {
            throw new \RuntimeException('The mail server did not accept it: '.mb_substr($e->getMessage(), 0, 300));
        }

        return ['ok' => true];
    }

    private function gatewayPost(string $url, array $fields): \Illuminate\Http\Client\Response
    {
        try {
            return Http::timeout(20)->asForm()->post($url, $fields);
        } catch (\Throwable $e) {
            report($e);
            throw new \RuntimeException('Could not reach the SMS gateway. Check the API address and the server\'s internet connection.');
        }
    }

    private function shopForOwner(?string $uid, string $shopId): void
    {
        $this->ownerOnly($uid);
        if (! Shop::query()->where('id', $shopId)->where('status', 'active')->exists()) {
            throw new \RuntimeException('Shop not found.');
        }
    }

    private function ownerOnly(?string $uid): void
    {
        if (! $uid || ! Authz::isSuperAdmin($uid) || Authz::requestedShop($uid) !== null) {
            throw new AuthorizationException('Only the organization owner can do this.');
        }
    }
}
