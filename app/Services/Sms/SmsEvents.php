<?php

namespace App\Services\Sms;

use App\Models\Customer;
use App\Models\Due;
use App\Models\Installment;
use App\Models\PersonalLedgerPerson;
use App\Models\PersonalLedgerTransaction;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\SmsAutomationRule;
use App\Models\SmsLog;
use App\Models\SmsSetting;
use App\Models\SmsTemplate;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\WarrantyClaim;
use App\Services\Authz;
use App\Services\Org\OrganizationIntegrations;
use App\Services\Party\CustomerQueryService;
use App\Services\Party\SupplierQueryService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Every message the system writes itself. Amounts, names and invoice numbers
 * are read from the saved records here, never taken from the screen.
 */
class SmsEvents
{
    /** The switches the organization owner controls, per shop. */
    public const EVENTS = [
        'sale_confirmation' => 'Sale',
        'sale_return' => 'Return / exchange',
        'sale_cancelled' => 'Cancelled sale',
        'payment_received' => 'Due / installment payment received',
        'warranty' => 'Warranty: received and ready',
        'service' => 'Servicing: received and ready',
        'service_reminder' => 'Servicing: reminder to collect',
        'purchase' => 'Purchase (to supplier)',
        'purchase_return' => 'Purchase return (to supplier)',
        'supplier_payment' => 'Payment to supplier',
        'ledger' => 'Amanat / Hawlat transaction',
        'due_reminder' => 'Due reminders (bulk)',
        'installment_reminder' => 'Installment reminders (bulk)',
    ];

    public function __construct(private SendSmsService $sms) {}

    /** Called after a successful action; the SMS goes out once the reply is sent. */
    public function afterRpc(?string $uid, string $name, array $args, mixed $result): void
    {
        $r = is_array($result) ? $result : [];
        $job = match ($name) {
            'complete_pos_sale' => isset($r['sale_id']) ? fn () => $this->sale($r['sale_id'], $uid) : null,
            'cancel_sale' => isset($r['sale_id']) ? fn () => $this->cancelled($r['sale_id'], $uid) : null,
            'process_return_exchange' => isset($r['return_id']) ? fn () => $this->returned($r['return_id'], $uid) : null,
            'collect_sale_due' => fn () => $this->paid(
                Sale::withoutShopScope()->whereKey($args['_sale_id'] ?? null)->value('customer_id'),
                (float) ($args['_amount'] ?? 0), $args['_sale_id'] ?? null, $uid),
            'collect_customer_bulk_due' => fn () => $this->paid(
                $args['_customer_id'] ?? null, (float) ($r['total_applied'] ?? 0), $args['_customer_id'] ?? null, $uid),
            // These two return the new record's id itself.
            'create_quick_purchase' => is_string($result) ? fn () => $this->purchased($result, $uid) : null,
            'pur_post_return', 'pur_post_product_return' => is_string($result) ? fn () => $this->supplierReturned($result, $uid) : null,
            'warranty_create_claim' => isset($r['claim_id']) ? fn () => $this->warranty($r['claim_id'], 'warranty_received', $uid) : null,
            'warranty_advance_claim' => isset($r['claim_id']) && ($r['status'] ?? '') === 'received_from_service'
                ? fn () => $this->warranty($r['claim_id'], 'warranty_ready', $uid) : null,
            'service_create' => isset($r['job_id']) && empty($r['duplicate'])
                ? fn () => $this->servicing($r['job_id'], 'service_received', $uid) : null,
            'service_set_status' => ! empty($r['changed']) && in_array($r['status'] ?? '', ['ready', 'not_repaired'], true)
                ? fn () => $this->servicing($r['job_id'], $r['status'] === 'ready' ? 'service_ready' : 'service_not_repaired', $uid) : null,
            default => null,
        };

        if ($job) {
            \Illuminate\Support\defer(fn () => rescue($job));
        }
    }

    public function sale(string $saleId, ?string $uid): void
    {
        $sale = Sale::withoutShopScope()->find($saleId);
        $customer = $sale?->customer_id ? Customer::withoutShopScope()->find($sale->customer_id) : null;
        if (! $customer?->phone) {
            return;
        }
        $this->send($sale->shop_id, $uid, 'sale_confirmation', $customer->phone, $customer->name, [
            'customer_name' => $customer->name,
            'invoice_no' => $this->invoice($sale),
            'total_amount' => $this->money($sale->total_amount),
            'paid_amount' => $this->money($sale->paid_amount),
            'due_amount' => $this->money($sale->due_amount),
            'total_due' => $this->money($this->customerDue($customer->id)),
        ], 'sale', $sale->id);
    }

    public function cancelled(string $saleId, ?string $uid): void
    {
        $sale = Sale::withoutShopScope()->find($saleId);
        $customer = $sale?->customer_id ? Customer::withoutShopScope()->find($sale->customer_id) : null;
        if (! $customer?->phone) {
            return;
        }
        $this->send($sale->shop_id, $uid, 'sale_cancelled', $customer->phone, $customer->name, [
            'customer_name' => $customer->name,
            'invoice_no' => $this->invoice($sale),
            'total_amount' => $this->money($sale->total_amount),
            'total_due' => $this->money($this->customerDue($customer->id)),
        ], 'sale', $sale->id);
    }

    public function returned(string $returnId, ?string $uid): void
    {
        $return = SalesReturn::withoutShopScope()->find($returnId);
        $sale = $return ? Sale::withoutShopScope()->find($return->sale_id) : null;
        $customerId = $return?->customer_id ?: $sale?->customer_id;
        $customer = $customerId ? Customer::withoutShopScope()->find($customerId) : null;
        if (! $customer?->phone) {
            return;
        }
        $template = $return->return_type === 'exchange' ? 'sale_exchange' : 'sale_return';
        $this->send($return->shop_id, $uid, $template, $customer->phone, $customer->name, [
            'customer_name' => $customer->name,
            'invoice_no' => $this->invoice($sale),
            'return_amount' => $this->money($return->total_return_value),
            'refund_amount' => $this->money($return->refund_amount),
            'exchange_amount' => $this->money($return->exchange_value),
            'total_due' => $this->money($this->customerDue($customer->id)),
        ], 'return', $return->id);
    }

    public function paid(?string $customerId, float $amount, ?string $relatedId, ?string $uid): void
    {
        $customer = $customerId ? Customer::withoutShopScope()->find($customerId) : null;
        if (! $customer?->phone || $amount <= 0) {
            return;
        }
        $due = $this->money($this->customerDue($customer->id));
        $this->send($customer->shop_id, $uid, 'payment_received', $customer->phone, $customer->name, [
            'customer_name' => $customer->name,
            'paid_amount' => $this->money($amount),
            'due_amount' => $due,
            'total_due' => $due,
        // Every collection is its own message, not a repeat of the last one.
        ], 'payment', $relatedId, true);
    }

    public function purchased(string $purchaseId, ?string $uid): ?array
    {
        $purchase = Purchase::withoutShopScope()->find($purchaseId);
        $supplier = $purchase ? Supplier::withoutShopScope()->find($purchase->supplier_id) : null;
        if (! $supplier?->phone || $purchase->status !== 'confirmed') {
            return null;
        }

        return $this->send($purchase->shop_id, $uid, 'supplier_purchase', $supplier->phone, $supplier->name, [
            'supplier_name' => $supplier->name,
            'company_name' => $supplier->company_name,
            'invoice_no' => (string) $purchase->invoice_no,
            'total_amount' => $this->money($purchase->total_amount),
            'paid_amount' => $this->money($purchase->paid_amount),
            'due_amount' => $this->money($purchase->due_amount),
            'balance' => $this->supplierBalanceText($this->supplierBalance($supplier->id)),
        ], 'purchase', $purchase->id);
    }

    public function supplierReturned(string $returnId, ?string $uid): ?array
    {
        $return = PurchaseReturn::withoutShopScope()->find($returnId);
        $supplier = $return ? Supplier::withoutShopScope()->find($return->supplier_id) : null;
        if (! $supplier?->phone || $return->status !== 'posted') {
            return null;
        }

        return $this->send($return->shop_id, $uid, 'supplier_return', $supplier->phone, $supplier->name, [
            'supplier_name' => $supplier->name,
            'company_name' => $supplier->company_name,
            'return_amount' => $this->money((float) $return->return_value ?: (float) $return->total_amount),
            'balance' => $this->supplierBalanceText($this->supplierBalance($supplier->id)),
        ], 'purchase_return', $return->id);
    }

    public function warranty(string $claimId, string $template, ?string $uid): ?array
    {
        $claim = WarrantyClaim::withoutGlobalScopes()->find($claimId);
        if (! $claim?->customer_phone) {
            return null;
        }
        $charge = (float) $claim->customer_charge;

        return $this->send($claim->shop_id, $uid, $template, $claim->customer_phone, $claim->customer_name, [
            'customer_name' => $claim->customer_name,
            'product_name' => (string) DB::table('products')->where('id', $claim->product_id)->value('name'),
            'claim_no' => $claim->claim_no,
            'charge' => $charge > 0 ? 'সার্ভিস চার্জ '.$this->money($charge).' টাকা।' : '',
        // Received and ready are two different messages about one claim.
        ], 'warranty', $claim->id, true);
    }

    public function servicing(string $jobId, string $template, ?string $uid): ?array
    {
        $job = DB::table('service_jobs')->where('id', $jobId)->first();
        if (! $job?->customer_phone) {
            return null;
        }

        return $this->send($job->shop_id, $uid, $template, $job->customer_phone, $job->customer_name, [
            'customer_name' => $job->customer_name,
            'device' => $job->device,
            'job_no' => $job->job_no,
            'price' => $this->money((float) $job->price),
            'delivery_time' => $job->promised_at ? Carbon::parse($job->promised_at)->format('d/m/Y h:i A') : 'পরে জানানো হবে',
        // Received and ready are two different messages about one job.
        ], 'service', $job->id, true);
    }

    public function supplierPayment(string $paymentId, string $shopId, ?string $uid): ?array
    {
        $payment = SupplierPayment::withoutShopScope()->where('shop_id', $shopId)->whereKey($paymentId)->first();
        $supplier = $payment ? Supplier::withoutShopScope()->find($payment->supplier_id) : null;
        if (! $supplier?->phone) {
            return null;
        }

        return $this->send($shopId, $uid, 'supplier_payment', $supplier->phone, $supplier->name, [
            'supplier_name' => $supplier->name,
            'company_name' => $supplier->company_name,
            'paid_amount' => $this->money($payment->amount),
            'amount' => $this->money($payment->amount),
            'due_amount' => $this->money(max(0, $this->supplierBalance($supplier->id))),
            'balance' => $this->supplierBalanceText($this->supplierBalance($supplier->id)),
        ], 'supplier_payment', $payment->id);
    }

    public function ledger(string $transactionId, string $shopId, ?string $uid, bool $force = false): ?array
    {
        $tx = PersonalLedgerTransaction::withoutShopScope()->where('shop_id', $shopId)->whereKey($transactionId)->first();
        $person = $tx ? PersonalLedgerPerson::withoutShopScope()->find($tx->person_id) : null;
        if (! $person?->phone || $tx->status === 'voided') {
            return null;
        }

        return $this->send($shopId, $uid, 'ledger_'.$tx->transaction_type, $person->phone, $person->name, [
            'person_name' => $person->name,
            'amount' => $this->money(abs((float) $tx->amount)),
            'purpose' => (string) $tx->purpose,
            'balance' => $this->balanceText((float) $tx->balance_after),
        ], 'personal_ledger', $tx->id, $force);
    }

    /**
     * A message a person sends by hand: the whole balance in one text. Nothing
     * is written when there is nothing to tell.
     *
     * @return array{phone:string,name:string,message:string,message_type:string,shop_id:string,related_module:string,related_id:string}
     */
    public function compose(?string $uid, string $kind, string $id): array
    {
        $shopId = Authz::currentShopId($uid);
        if (! $uid || ! $shopId) {
            throw new \RuntimeException('Choose a shop first.');
        }
        $mine = fn (string $model, ?string $key = null) => $model::withoutShopScope()->where('shop_id', $shopId)->whereKey($key ?? $id)->first()
            ?? throw new \RuntimeException('Record not found.');
        $nothing = fn (string $text = 'Nothing is due, so there is no reminder to send.') => throw new \RuntimeException($text);

        switch ($kind) {
            case 'customer_due':
            case 'due':
                // A due row still sends everything the customer owes, as one figure.
                $row = $kind === 'due' ? $mine(Due::class) : null;
                $who = $mine(Customer::class, $row?->customer_id);
                $total = $this->customerDue($who->id);
                if ($total <= 0) {
                    $nothing();
                }
                [$template, $type, $vars, $module, $related] = ['due_reminder', 'due_reminder',
                    ['customer_name' => $who->name, 'due_amount' => $this->money($total)], 'due_reminder', $who->id];
                break;
            case 'installment':
                $row = $mine(Installment::class);
                $who = $mine(Customer::class, $row->customer_id);
                $due = (float) $row->remaining_amount;
                if ($due <= 0) {
                    $nothing();
                }
                [$template, $type, $vars, $module, $related] = ['installment_reminder', 'installment_reminder', [
                    'customer_name' => $who->name,
                    'due_amount' => $this->money($due),
                    'invoice_no' => $this->invoice(Sale::withoutShopScope()->find($row->sale_id)),
                    'amount' => $this->money(min((float) $row->monthly_amount, $due)),
                    'due_date' => $this->nextInstallmentDate($row)->format('d/m/Y'),
                ], 'installment_reminder', $row->id];
                break;
            case 'ledger':
            case 'ledger_due':
                $who = $mine(PersonalLedgerPerson::class);
                $balance = round((float) $who->current_balance, 2);
                if ($balance == 0) {
                    $nothing('This account is settled, so there is nothing to send.');
                }
                $amount = $this->money(abs($balance));
                [$template, $type, $vars, $module, $related] = [
                    $balance < 0 ? 'ledger_due_reminder' : 'ledger_balance_payable', 'personal_ledger',
                    ['person_name' => $who->name, 'due_amount' => $amount, 'amount' => $amount], 'personal_ledger_balance', $who->id];
                break;
            case 'supplier':
                $who = $mine(Supplier::class);
                $balance = round($this->supplierBalance($who->id), 2);
                if ($balance == 0) {
                    $nothing('Nothing is owed either way, so there is nothing to send.');
                }
                $amount = $this->money(abs($balance));
                [$template, $type, $vars, $module, $related] = [
                    $balance > 0 ? 'supplier_due_statement' : 'supplier_advance_statement', 'supplier_statement',
                    ['supplier_name' => $who->name, 'company_name' => $who->company_name, 'due_amount' => $amount, 'amount' => $amount], 'supplier_statement', $who->id];
                break;
            default:
                throw new \RuntimeException('Unknown reminder.');
        }

        $body = $this->template($shopId, $template)?->body ?? SmsDefaults::TEMPLATES[$template][1];

        return [
            'phone' => (string) $who->phone,
            'name' => (string) $who->name,
            'message' => $this->render($body, $vars + ['shop_name' => $this->shopName($shopId)]),
            'message_type' => $type,
            'shop_id' => $shopId,
            'related_module' => $module,
            'related_id' => $related,
        ];
    }

    /** One tap: write the balance message and send it. */
    public function sendNow(?string $uid, string $kind, string $id): array
    {
        $m = $this->compose($uid, $kind, $id);
        $digits = preg_replace('/\D/', '', $m['phone']);
        if (strlen($digits) < 10) {
            return ['ok' => false, 'error' => 'No mobile number is saved for '.$m['name'].'.'];
        }
        // A second tap (or a second device) must not pay for the same text again.
        $justSent = SmsLog::withoutShopScope()->where('shop_id', $m['shop_id'])->where('message_body', $m['message'])
            ->where('recipient_phone', 'like', '%'.substr($digits, -10))->where('status', 'sent')
            ->where('created_at', '>=', now()->subMinute())->exists();
        if ($justSent) {
            return ['ok' => false, 'error' => 'This SMS was just sent. Wait a minute before sending it again.'];
        }

        $result = $this->sms->deliver($m['shop_id'], $uid, [
            'recipient_phone' => $m['phone'], 'recipient_name' => $m['name'], 'message_body' => $m['message'],
            'message_type' => $m['message_type'], 'related_module' => $m['related_module'], 'related_id' => $m['related_id'],
            'force' => true,
        ]);

        return $result + ['name' => $m['name'], 'phone' => $m['phone'], 'message' => $m['message']];
    }

    /** Whether this shop sends SMS, and which kinds. */
    public function status(?string $uid): array
    {
        $shopId = Authz::currentShopId($uid);
        $events = [];
        foreach (array_keys(self::EVENTS) as $event) {
            $events[$event] = $shopId ? $this->eventOn($shopId, $event) : false;
        }

        return ['enabled' => $shopId ? $this->shopOn($shopId) : false, 'events' => $events];
    }

    public function shopOn(string $shopId): bool
    {
        $settings = SmsSetting::withoutShopScope()->where('shop_id', $shopId)->orderBy('created_at')->first();

        return (bool) $settings?->is_enabled && OrganizationIntegrations::gatewayFor($settings) !== null;
    }

    public function eventOn(string $shopId, string $event): bool
    {
        $value = SmsAutomationRule::withoutShopScope()->where('shop_id', $shopId)->where('rule_type', $event)->value('is_enabled');

        return $value === null ? (SmsDefaults::RULES[$event][2] ?? false) : (bool) $value;
    }

    /** Sends one automatic message, or nothing when the shop or the event is switched off. */
    public function send(string $shopId, ?string $uid, string $template, string $phone, ?string $name, array $variables, string $module, ?string $relatedId, bool $force = false): ?array
    {
        $event = match (true) {
            str_starts_with($template, 'ledger_') => 'ledger',
            str_starts_with($template, 'warranty_') => 'warranty',
            $template === 'service_reminder' => 'service_reminder',
            str_starts_with($template, 'service_') => 'service',
            $template === 'sale_exchange' => 'sale_return',
            $template === 'supplier_purchase' => 'purchase',
            $template === 'supplier_return' => 'purchase_return',
            default => $template,
        };
        $type = $event === 'ledger' ? 'personal_ledger' : $event;
        if (! $this->shopOn($shopId) || ! $this->eventOn($shopId, $event)) {
            return ['ok' => false, 'status' => 'skipped', 'reason' => 'rule_disabled', 'error' => 'SMS is switched off for this'];
        }

        $row = $this->template($shopId, $template);
        if ($row && ! $row->is_enabled) {
            return ['ok' => false, 'status' => 'skipped', 'reason' => 'template_disabled', 'error' => 'This message template is switched off'];
        }
        $body = $row?->body ?? SmsDefaults::TEMPLATES[$template][1] ?? null;
        if (! $body) {
            return null;
        }

        return $this->sms->deliver($shopId, $uid, [
            'recipient_phone' => $phone,
            'recipient_name' => $name,
            'message_body' => $this->render($body, $variables + ['shop_name' => $this->shopName($shopId)]),
            'message_type' => $type,
            'related_module' => $module,
            'related_id' => $relatedId,
            'force' => $force,
        ]);
    }

    public function money(mixed $value): string
    {
        $n = round((float) $value, 2);

        return number_format($n, $n == floor($n) ? 0 : 2);
    }

    public function customerDue(string $customerId): float
    {
        return max(0, app(CustomerQueryService::class)->balance($customerId));
    }

    /** The name customers know the shop by: the SMS name first, if the owner set one. */
    public function shopName(string $shopId): string
    {
        $sms = trim((string) SmsSetting::withoutShopScope()->where('shop_id', $shopId)->orderBy('created_at')->value('display_name'));
        if ($sms !== '') {
            return $sms;
        }

        $s = DB::table('shop_settings')->where('shop_id', $shopId)->first(['invoice_display_name', 'business_name', 'shop_name']);

        return (string) collect([$s?->invoice_display_name, $s?->business_name, $s?->shop_name,
            DB::table('shops')->where('id', $shopId)->value('name')])->first(fn ($v) => trim((string) $v) !== '');
    }

    public function nextInstallmentDate(Installment $i): Carbon
    {
        $paid = (float) $i->monthly_amount > 0
            ? (int) floor(((float) $i->total_amount - (float) $i->remaining_amount) / (float) $i->monthly_amount + 0.0001)
            : 0;

        return Carbon::parse($i->start_date)->startOfDay()->addMonths(min($paid + 1, max(1, (int) $i->installment_count)));
    }

    private function template(string $shopId, string $type): ?SmsTemplate
    {
        return SmsTemplate::withoutShopScope()->where('shop_id', $shopId)->where('template_type', $type)
            ->orderByRaw("language = 'bn' desc")->orderByDesc('updated_at')->first();
    }

    private function render(string $body, array $vars): string
    {
        $text = (string) preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($vars[$m[1]] ?? ''), $body);

        return trim((string) preg_replace('/ {2,}/', ' ', str_replace('()', '', $text)));
    }

    private function balanceText(float $balance): string
    {
        return match (true) {
            $balance > 0 => 'এখন আপনার জমা '.$this->money($balance).' টাকা।',
            $balance < 0 => 'এখন আপনার কাছে পাওনা '.$this->money(-$balance).' টাকা।',
            default => 'এখন কোনো বাকি নেই।',
        };
    }

    /** Positive: the shop owes the supplier. */
    private function supplierBalance(string $supplierId): float
    {
        return app(SupplierQueryService::class)->balance($supplierId);
    }

    private function supplierBalanceText(float $balance): string
    {
        return match (true) {
            $balance > 0 => 'এখন আপনার পাওনা '.$this->money($balance).' টাকা।',
            $balance < 0 => 'আমাদের অগ্রিম জমা '.$this->money(-$balance).' টাকা।',
            default => 'এখন কোনো বাকি নেই।',
        };
    }

    private function invoice(?Sale $sale): string
    {
        return (string) ($sale?->business_invoice_no ?: $sale?->invoice_no);
    }
}
