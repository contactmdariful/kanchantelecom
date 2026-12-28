<?php

namespace App\Services\Sms;

use App\Models\SmsLog;
use App\Models\SmsSetting;
use App\Services\Authz;
use App\Services\Org\OrganizationIntegrations;
use Illuminate\Support\Facades\Http;

/**
 * Posts a message to the BulkSMS BD HTTP API and logs the outcome. The active
 * settings row is the shop's oldest one; the BD phone number is normalized and
 * a message already sent for the same record is not sent twice unless forced.
 */
class SendSmsService
{
    /**
     * A request from the screen.
     *
     * @return array{0:int,1:array} [status, body]
     */
    public function send(?string $callerId, array $body): array
    {
        if (! $callerId) {
            return [401, ['error' => 'Unauthorized']];
        }
        $shopId = Authz::currentShopId($callerId);
        if (! $shopId) {
            return [200, ['ok' => false, 'status' => 'skipped', 'reason' => 'no_shop', 'error' => 'Choose a shop first']];
        }

        $message = (string) ($body['message_body'] ?? '');
        $template = $body['template_type'] ?? null;
        $relatedId = $body['related_id'] ?? null;

        if ($message === '') {
            // Written from the saved record, so the amounts are always the real ones.
            if (in_array($template, ['supplier_payment', 'ledger'], true) && $relatedId) {
                $events = app(SmsEvents::class);
                $result = $template === 'ledger'
                    ? $events->ledger($relatedId, $shopId, $callerId, (bool) ($body['force'] ?? false))
                    : $events->supplierPayment($relatedId, $shopId, $callerId);

                return [200, $result ?? ['ok' => false, 'status' => 'skipped', 'reason' => 'no_phone', 'error' => 'No phone number for this record']];
            }
            // Sales and collections now send their own message; an old screen asking again is ignored.
            if (in_array($template, ['sale_confirmation', 'payment_received'], true)) {
                return [200, ['ok' => false, 'status' => 'skipped', 'reason' => 'sent_by_server']];
            }

            return [400, ['ok' => false, 'error' => 'message_body required']];
        }

        if (! is_string($body['recipient_phone'] ?? null) || $body['recipient_phone'] === '') {
            return [400, ['ok' => false, 'error' => 'recipient_phone required']];
        }
        if (($body['message_type'] ?? null) === 'personal_ledger' && ($body['related_module'] ?? null) === 'personal_ledger'
            && ! app(SmsEvents::class)->eventOn($shopId, 'ledger')) {
            return [200, ['ok' => false, 'status' => 'skipped', 'reason' => 'rule_disabled', 'error' => 'SMS is switched off for this']];
        }

        return [200, $this->deliver($shopId, $callerId, $body)];
    }

    /** Sends a finished message for a shop and records it. */
    public function deliver(string $shopId, ?string $callerId, array $body): array
    {
        $recipientPhone = (string) $body['recipient_phone'];
        $recipientName = $body['recipient_name'] ?? null;
        $finalBody = (string) $body['message_body'];
        $messageType = $body['message_type'] ?? null;
        $relatedModule = $body['related_module'] ?? null;
        $relatedId = $body['related_id'] ?? null;
        $force = (bool) ($body['force'] ?? false);

        $settings = SmsSetting::withoutShopScope()->where('shop_id', $shopId)->orderBy('created_at')->first();

        if (! $settings || ! $settings->is_enabled) {
            SmsLog::create([
                'shop_id' => $shopId,
                'recipient_name' => $recipientName,
                'recipient_phone' => $recipientPhone,
                'message_type' => $messageType,
                'message_body' => $finalBody,
                'related_module' => $relatedModule,
                'related_id' => $relatedId,
                'status' => 'skipped',
                'error_message' => 'SMS system disabled',
                'sent_by' => $callerId,
            ]);

            return ['ok' => false, 'status' => 'skipped', 'reason' => 'sms_disabled', 'error' => 'SMS is switched off for this shop'];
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
                'message_body' => $finalBody,
                'related_module' => $relatedModule,
                'related_id' => $relatedId,
                'status' => 'failed',
                'error_message' => 'Missing API key or Sender ID',
                'sent_by' => $callerId,
            ]);

            return ['ok' => false, 'status' => 'failed', 'reason' => 'missing_credentials', 'error' => 'SMS account is not set up'];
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

            return ['ok' => false, 'status' => 'skipped', 'reason' => 'invalid_phone', 'error' => 'The phone number is not a valid Bangladeshi mobile number'];
        }

        if (! $force && $relatedId && $messageType) {
            $existing = SmsLog::withoutShopScope()->where('related_id', $relatedId)
                ->where('message_type', $messageType)
                ->where('status', 'sent')
                ->first();
            if ($existing) {
                return ['ok' => true, 'status' => 'duplicate', 'log_id' => $existing->id];
            }
        }

        $providerResponse = null;
        $status = 'failed';
        $errorMessage = null;

        try {
            $response = Http::timeout(20)->asForm()->post($gateway['url'], [
                'api_key' => $gateway['key'],
                // Bangla must go as unicode.
                'type' => preg_match('/[^\x00-\x7F]/', $finalBody) ? 'unicode' : 'text',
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

        return ['ok' => $status === 'sent', 'status' => $status, 'log_id' => $log->id, 'error' => $errorMessage];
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
