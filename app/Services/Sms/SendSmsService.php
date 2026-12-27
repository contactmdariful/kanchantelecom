<?php

namespace App\Services\Sms;

use App\Models\SmsAutomationRule;
use App\Models\SmsLog;
use App\Models\SmsSetting;
use App\Models\SmsTemplate;
use App\Services\Authz;
use App\Services\Org\OrganizationIntegrations;
use Illuminate\Support\Facades\Http;

/**
 * Faithful port of the `send-sms` edge function: resolves the active SMS
 * settings row (oldest by created_at, exactly like the original - this
 * app has one active provider configuration, not a per-shop setting,
 * so no shop_id filter is applied here either, matching current
 * production behavior), resolves message body from a direct body or a
 * named template, normalizes the BD phone number, de-dupes against an
 * already-sent log for the same related_id+type unless force=true, posts
 * to the BulkSMS BD HTTP API, and logs the outcome either way.
 */
class SendSmsService
{
    /** @return array{0:int,1:array} [status, body] */
    public function send(?string $callerId, array $body): array
    {
        if (! $callerId) {
            return [401, ['error' => 'Unauthorized']];
        }

        $recipientPhone = $body['recipient_phone'] ?? null;
        if (! is_string($recipientPhone) || $recipientPhone === '') {
            return [400, ['ok' => false, 'error' => 'recipient_phone required']];
        }

        // sms_logs.shop_id is NOT NULL with a Postgres default of
        // current_shop_id() in the original schema - the edge function
        // never sets it explicitly and relies on that server-side
        // default, so it must be resolved explicitly here instead.
        $shopId = Authz::currentShopId($callerId);

        $recipientName = $body['recipient_name'] ?? null;
        $directBody = $body['message_body'] ?? null;
        $messageType = $body['message_type'] ?? ($body['template_type'] ?? null);
        $templateType = $body['template_type'] ?? null;
        $variables = is_array($body['variables'] ?? null) ? $body['variables'] : [];
        $relatedModule = $body['related_module'] ?? null;
        $relatedId = $body['related_id'] ?? null;
        $force = (bool) ($body['force'] ?? false);

        // A super admin is not narrowed by the shop scope, so narrow explicitly.
        $mine = fn ($q) => $shopId ? $q->where('shop_id', $shopId) : $q;
        $settings = $mine(SmsSetting::query())->orderBy('created_at', 'asc')->first();

        if (! $settings || ! $settings->is_enabled) {
            SmsLog::create([
                'shop_id' => $shopId,
                'recipient_name' => $recipientName,
                'recipient_phone' => $recipientPhone,
                'message_type' => $messageType,
                'message_body' => $directBody ?? '(disabled)',
                'related_module' => $relatedModule,
                'related_id' => $relatedId,
                'status' => 'skipped',
                'error_message' => 'SMS system disabled',
                'sent_by' => $callerId,
            ]);

            return [200, ['ok' => false, 'status' => 'skipped', 'reason' => 'sms_disabled']];
        }

        // Messages the app sends on its own (not typed by a person) follow the
        // automation switches.
        if (! $directBody && in_array($templateType, ['sale_confirmation', 'payment_received'], true)
            && ! $mine(SmsAutomationRule::query())->where('rule_type', $templateType)->value('is_enabled')) {
            return [200, ['ok' => false, 'status' => 'skipped', 'reason' => 'rule_disabled']];
        }

        // A shop's own gateway first, else the organization's.
        $own = $settings->api_key && $settings->sender_id;
        $gateway = $own
            ? ['key' => $settings->api_key, 'sender' => $settings->sender_id, 'url' => $settings->api_base_url ?: 'http://bulksmsbd.net/api/smsapi']
            : OrganizationIntegrations::smsGateway();

        if (! $gateway) {
            SmsLog::create([
                'shop_id' => $shopId,
                'recipient_name' => $recipientName,
                'recipient_phone' => $recipientPhone,
                'message_type' => $messageType,
                'message_body' => $directBody ?? '(missing config)',
                'related_module' => $relatedModule,
                'related_id' => $relatedId,
                'status' => 'failed',
                'error_message' => 'Missing API key or Sender ID',
                'sent_by' => $callerId,
            ]);

            return [200, ['ok' => false, 'status' => 'failed', 'reason' => 'missing_credentials']];
        }

        $finalBody = $directBody;
        if (! $finalBody && $templateType) {
            $template = $mine(SmsTemplate::query())->where('template_type', $templateType)
                ->where('language', 'en')
                ->first();
            if (! $template || ! $template->is_enabled) {
                return [200, ['ok' => false, 'status' => 'skipped', 'reason' => 'template_disabled']];
            }
            $finalBody = $this->renderTemplate($template->body, $variables);
        }
        if (! $finalBody) {
            return [400, ['ok' => false, 'error' => 'message_body or template_type required']];
        }

        $normalized = $this->normalizeBdPhone($recipientPhone);
        if (! $normalized) {
            SmsLog::create([
                'shop_id' => $shopId,
                'recipient_name' => $recipientName,
                'recipient_phone' => $recipientPhone,
                'message_type' => $messageType,
                'message_body' => $finalBody,
                'related_module' => $relatedModule,
                'related_id' => $relatedId,
                'status' => 'skipped',
                'error_message' => 'Invalid phone number',
                'sent_by' => $callerId,
            ]);

            return [200, ['ok' => false, 'status' => 'skipped', 'reason' => 'invalid_phone']];
        }

        if (! $force && $relatedId && $messageType) {
            $existing = SmsLog::where('related_id', $relatedId)
                ->where('message_type', $messageType)
                ->where('status', 'sent')
                ->first();
            if ($existing) {
                return [200, ['ok' => true, 'status' => 'duplicate', 'log_id' => $existing->id]];
            }
        }

        $providerResponse = null;
        $status = 'failed';
        $errorMessage = null;

        try {
            $response = Http::timeout(20)->asForm()->post($gateway['url'], [
                'api_key' => $gateway['key'],
                'type' => 'text',
                'number' => $normalized,
                'senderid' => $gateway['sender'],
                'message' => $finalBody,
            ]);
            $text = $response->body();
            $decoded = json_decode($text, true);
            $providerResponse = is_array($decoded) ? $decoded : ['raw' => $text];
            $code = $providerResponse['response_code'] ?? ($providerResponse['code'] ?? null);
            if ($response->successful() && ((string) $code === '202' || $code === null)) {
                $status = 'sent';
            } else {
                $errorMessage = $providerResponse['error_message'] ?? OrganizationIntegrations::describeSmsError($code) ?? ('HTTP '.$response->status());
            }
        } catch (\Throwable $e) {
            $errorMessage = $e->getMessage();
        }

        $log = SmsLog::create([
                'shop_id' => $shopId,
            'recipient_name' => $recipientName,
            'recipient_phone' => $normalized,
            'message_type' => $messageType,
            'message_body' => $finalBody,
            'related_module' => $relatedModule,
            'related_id' => $relatedId,
            'status' => $status,
            'provider_response' => $providerResponse ? json_encode($providerResponse) : null,
            'error_message' => $errorMessage,
            'sent_by' => $callerId,
            'sent_at' => $status === 'sent' ? now() : null,
        ]);

        return [200, ['ok' => $status === 'sent', 'status' => $status, 'log_id' => $log->id, 'error' => $errorMessage]];
    }

    private function renderTemplate(string $body, array $vars): string
    {
        return (string) preg_replace_callback('/\{(\w+)\}/', function ($m) use ($vars) {
            $v = $vars[$m[1]] ?? null;

            return $v === null ? '' : (string) $v;
        }, $body);
    }

    /** Mirrors normalizeBdPhone() in the edge function exactly. */
    private function normalizeBdPhone(?string $input): ?string
    {
        if (! $input) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $input);
        if (! $digits) {
            return null;
        }
        $len = strlen($digits);
        if ($len === 11 && str_starts_with($digits, '01')) {
            return '88'.$digits;
        }
        if ($len === 13 && str_starts_with($digits, '8801')) {
            return $digits;
        }
        if ($len === 14 && str_starts_with($digits, '88801')) {
            return substr($digits, 1);
        }
        if ($len === 10 && str_starts_with($digits, '1')) {
            return '880'.$digits;
        }

        return null;
    }
}
