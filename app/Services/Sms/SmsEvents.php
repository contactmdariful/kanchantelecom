<?php

namespace App\Services\Sms;

use App\Models\Customer;
use App\Models\Due;
use App\Models\Installment;
use App\Models\PersonalLedgerPerson;
use App\Models\PersonalLedgerTransaction;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\SmsAutomationRule;
use App\Models\SmsSetting;
use App\Models\SmsTemplate;
use App\Models\Supplier;
use App\Models\SupplierPayment;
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
        'due_reminder' => 'Due reminder (Run Now)',
        'installment_reminder' => 'Installment reminder (Run Now)',
        'supplier_payment' => 'Supplier payment',
        'ledger' => 'Amanat / Hawlat transaction',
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
            'due_amount' => $this->money(max(0, app(SupplierQueryService::class)->balance($supplier->id))),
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
            'purpose' => $tx->purpose ?: '-',
            'balance' => $this->balanceText((float) $tx->balance_after),
        ], 'personal_ledger', $tx->id, $force);
    }

    /** The reminder a person is about to send by hand, ready to read and edit. */
    public function compose(?string $uid, string $kind, string $id): array
    {
        $shopId = Authz::currentShopId($uid);
        if (! $uid || ! $shopId) {
            throw new \RuntimeException('Choose a shop first.');
        }
        $mine = fn (string $model) => $model::withoutShopScope()->where('shop_id', $shopId)->whereKey($id)->first()
            ?? throw new \RuntimeException('Record not found.');
        $nothingDue = fn () => new \RuntimeException('Nothing is due, so there is no reminder to send.');

        switch ($kind) {
            case 'customer_due':
                $who = $mine(Customer::class);
                $due = $this->customerDue($who->id);
                [$template, $type, $vars] = ['due_reminder', 'due_reminder', ['customer_name' => $who->name]];
                break;
            case 'due':
                $row = $mine(Due::class);
                $who = Customer::withoutShopScope()->find($row->customer_id);
                $due = (float) $row->remaining_amount;
                [$template, $type, $vars] = ['due_reminder', 'due_reminder', [
                    'customer_name' => $who?->name,
                    'invoice_no' => $this->invoice(Sale::withoutShopScope()->find($row->sale_id)),
                ]];
                break;
            case 'installment':
                $row = $mine(Installment::class);
                $who = Customer::withoutShopScope()->find($row->customer_id);
                $due = (float) $row->remaining_amount;
                [$template, $type, $vars] = ['installment_reminder', 'installment_reminder', [
                    'customer_name' => $who?->name,
                    'invoice_no' => $this->invoice(Sale::withoutShopScope()->find($row->sale_id)),
                    'amount' => $this->money(min((float) $row->monthly_amount, $due)),
                    'due_date' => $this->nextInstallmentDate($row)->format('d/m/Y'),
                ]];
                break;
            case 'ledger_due':
                $who = $mine(PersonalLedgerPerson::class);
                $due = -(float) $who->current_balance;
                [$template, $type, $vars] = ['ledger_due_reminder', 'personal_ledger', ['person_name' => $who->name]];
                break;
            default:
                throw new \RuntimeException('Unknown reminder.');
        }

        if ($due <= 0) {
            throw $nothingDue();
        }

        $body = $this->template($shopId, $template)?->body ?? SmsDefaults::TEMPLATES[$template][1];

        return [
            'phone' => (string) $who?->phone,
            'name' => (string) $who?->name,
            'message' => $this->render($body, $vars + ['due_amount' => $this->money($due), 'shop_name' => $this->shopName($shopId)]),
            'message_type' => $type,
        ];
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

        return (bool) $settings?->is_enabled
            && (($settings->api_key && $settings->sender_id) || OrganizationIntegrations::smsGateway() !== null);
    }

    public function eventOn(string $shopId, string $event): bool
    {
        $value = SmsAutomationRule::withoutShopScope()->where('shop_id', $shopId)->where('rule_type', $event)->value('is_enabled');

        return $value === null ? (SmsDefaults::RULES[$event][2] ?? false) : (bool) $value;
    }

    /** Sends one automatic message, or nothing when the shop or the event is switched off. */
    public function send(string $shopId, ?string $uid, string $template, string $phone, ?string $name, array $variables, string $module, ?string $relatedId, bool $force = false): ?array
    {
        $event = str_starts_with($template, 'ledger_') ? 'ledger' : ($template === 'sale_exchange' ? 'sale_return' : $template);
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

    /** The name customers know the shop by. */
    public function shopName(string $shopId): string
    {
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
            $balance > 0 => 'জমা আছে '.$this->money($balance).'৳।',
            $balance < 0 => 'হাওলাত বাকি '.$this->money(-$balance).'৳।',
            default => 'কোনো বাকি নেই।',
        };
    }

    private function invoice(?Sale $sale): string
    {
        return (string) ($sale?->business_invoice_no ?: $sale?->invoice_no);
    }
}
