<?php

namespace App\Services\Activity;

use App\Services\Authz;
use App\Services\Db\QueryExecutor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * "Who did what": one line per action a user takes, written after the action
 * has succeeded. Recording never blocks or fails the action itself.
 */
class ActivityRecorder
{
    /**
     * Server action => [category, label, table, argument holding the record id,
     * argument holding the amount]. A "data." argument is read from the result.
     */
    private const ACTIONS = [
        'complete_pos_sale' => ['sale', 'New sale', 'sales', 'data.sale_id', null],
        'cancel_sale' => ['sale', 'Cancelled sale', 'sales', 'sale_id', null],
        'edit_sale_financial' => ['sale', 'Edited sale', 'sales', 'sale_id', null],
        'change_sale_payment_account' => ['sale', 'Changed receiving account', 'transactions', 'transaction_id', null],
        'collect_sale_due' => ['due', 'Collected due', 'sales', 'sale_id', 'amount'],
        'collect_customer_bulk_due' => ['due', 'Collected due', 'customers', 'customer_id', 'amount'],
        'reverse_due_collection' => ['due', 'Reversed due collection', 'due_collections', 'collection_id', null],
        'change_due_collection_account' => ['due', 'Changed account of a due collection', 'due_collections', 'collection_id', null],
        'post_cash_transaction' => ['cash', null, 'accounts', 'account_id', 'amount'],
        'void_cash_transaction' => ['cash', 'Voided cash entry', 'transactions', 'transaction_id', null],
        'edit_cash_transaction' => ['cash', 'Edited cash entry', 'transactions', 'transaction_id', null],
        'post_expense' => ['expense', 'Added expense', 'expenses', 'data.expense_id', null],
        'update_expense' => ['expense', 'Edited expense', 'expenses', 'expense_id', null],
        'void_expense' => ['expense', 'Voided expense', 'expenses', 'expense_id', null],
        'inv_adjust_stock' => ['stock', 'Adjusted stock', 'products', 'product_id', null],
        'inv_set_opening_stock' => ['stock', 'Set opening stock', 'products', 'product_id', null],
        'mark_item_damaged' => ['stock', 'Marked as damaged', 'stock_items', 'stock_item_id', null],
        'restore_damaged_item' => ['stock', 'Returned damaged item to stock', 'stock_items', 'stock_item_id', null],
        'scrap_damaged_item' => ['stock', 'Scrapped damaged item', 'stock_items', 'stock_item_id', null],
        'set_stock_expiry' => ['stock', 'Set expiry date', 'products', 'product_id', null],
        'update_batch_expiry' => ['stock', 'Changed expiry date', null, null, null],
        'repair_variant_colors_for_product' => ['stock', 'Repaired product colours', 'products', 'product_id', null],
        'resolve_drift_alert' => ['stock', 'Resolved a stock alert', null, null, null],
        'repair_imei_integrity' => ['stock', 'Repaired IMEI records', null, null, null],
        'create_personal_ledger_transaction' => ['ledger', 'Personal ledger entry', 'personal_ledger_transactions', 'data.ledger_transaction_id', null],
        'edit_personal_ledger_transaction' => ['ledger', 'Edited ledger entry', 'personal_ledger_transactions', 'transaction_id', null],
        'void_personal_ledger_transaction' => ['ledger', 'Voided ledger entry', 'personal_ledger_transactions', 'transaction_id', null],
        'create_quick_purchase' => ['purchase', 'New purchase', 'purchases', 'data', null],
        'update_quick_purchase' => ['purchase', 'Edited purchase', 'purchases', 'purchase_id', null],
        'edit_purchase' => ['purchase', 'Edited purchase', 'purchases', 'purchase_id', null],
        'update_purchase_metadata' => ['purchase', 'Edited purchase details', 'purchases', 'purchase_id', null],
        'cancel_purchase' => ['purchase', 'Cancelled purchase', 'purchases', 'purchase_id', null],
        'hard_delete_purchase' => ['purchase', 'Permanently deleted purchase', 'purchases', 'purchase_id', null],
        'pur_post_return' => ['purchase', 'Returned goods to supplier', 'purchase_returns', 'data', null],
        'pur_post_product_return' => ['purchase', 'Returned goods to supplier', 'purchase_returns', 'data', null],
        'pur_cancel_return' => ['purchase', 'Cancelled supplier return', 'purchase_returns', 'return_id', null],
        'process_return_exchange' => ['return', 'Return / exchange', 'returns', 'data.return_id', null],
        'void_return_exchange' => ['return', 'Voided return', 'returns', 'return_id', null],
        'archive_customer' => ['customer', 'Archived customer', 'customers', 'id', null],
        'restore_customer' => ['customer', 'Restored customer', 'customers', 'id', null],
        'update_customer_financials' => ['customer', 'Changed customer credit limit / opening balance', 'customers', 'id', null],
        'archive_supplier' => ['supplier', 'Archived supplier', 'suppliers', 'id', null],
        'restore_supplier' => ['supplier', 'Restored supplier', 'suppliers', 'id', null],
        'update_supplier_financials' => ['supplier', 'Changed supplier opening balance', 'suppliers', 'id', null],
        'archive_product' => ['product', 'Archived product', 'products', 'id', null],
        'restore_product' => ['product', 'Restored product', 'products', 'id', null],
        'hard_delete_stock_item' => ['stock', 'Permanently deleted stock unit', 'stock_items', 'stock_item_id', null],
        'hard_delete_account' => ['account', 'Permanently deleted account', 'accounts', 'account_id', null],
        'update_account_balance' => ['account', 'Changed account balance', 'accounts', 'account_id', 'delta'],
        'accounts_fresh_start' => ['account', 'Accounts fresh start', null, null, null],
        'lock_daily_closing' => ['account', 'Closed the day', null, null, null],
        'unlock_daily_closing' => ['account', 'Reopened a closed day', null, null, null],
        'service_create' => ['service', 'Received a device for servicing', 'service_jobs', 'data.job_id', null],
        'service_update' => ['service', 'Edited a service job', 'service_jobs', 'job_id', null],
        'service_set_status' => ['service', 'Changed service job status', 'service_jobs', 'job_id', null],
        'service_set_price' => ['service', 'Changed service price', 'service_jobs', 'job_id', 'price'],
        'service_log_call' => ['service', 'Logged a call to a service customer', 'service_jobs', 'job_id', null],
        'service_add_part' => ['service', 'Added a part to a service job', 'service_jobs', 'job_id', null],
        'service_remove_part' => ['service', 'Removed a part from a service job', 'service_jobs', 'job_id', null],
        'service_add_extra' => ['service', 'Added an extra service to a service job', 'service_jobs', 'job_id', 'charge'],
        'service_remove_extra' => ['service', 'Removed an extra service from a service job', 'service_jobs', 'job_id', null],
        'service_add_advance' => ['service', 'Took service advance', 'service_jobs', 'job_id', 'amount'],
        'service_refund_advance' => ['service', 'Returned service advance', 'service_jobs', 'job_id', 'amount'],
        'service_deliver' => ['service', 'Handed over a serviced device', 'service_jobs', 'job_id', 'final_price'],
        'service_cancel' => ['service', 'Cancelled a service job', 'service_jobs', 'job_id', null],
        'warranty_create_claim' => ['warranty', 'Received warranty claim', 'warranty_claims', 'data.claim_id', null],
        'warranty_advance_claim' => ['warranty', 'Updated warranty claim', 'warranty_claims', 'data.claim_id', null],
        'create_installment_plan' => ['due', 'Created instalment plan', 'sales', 'sale_id', null],
        'org_save_integrations' => ['settings', 'Changed SMS / email settings', null, null, null],
        'org_set_shop_sms' => ['settings', 'Switched shop SMS', null, null, null],
        'org_set_shop_sms_event' => ['settings', 'Switched an SMS type', null, null, null],
        'org_save_shop_sms' => ['settings', 'Changed shop SMS settings', null, null, null],
        'org_save_sms_template' => ['settings', 'Changed an SMS message text', null, null, null],
        'send_stock_transfer' => ['stock', 'Sent stock to another shop', 'stock_transfers', 'data.id', null],
        'receive_stock_transfer' => ['stock', 'Received stock from another shop', 'stock_transfers', 'data.id', null],
        'cancel_stock_transfer' => ['stock', 'Cancelled stock transfer', 'stock_transfers', 'data.id', null],
        'create_shop_impersonation' => ['auth', 'Opened shop', 'shops', 'shop_id', null],
    ];

    /** Tables written directly by the app; anything else is bookkeeping. */
    private const TABLES = [
        'products' => ['product', 'product'], 'product_variants' => ['product', 'product variant'],
        'product_images' => ['product', 'product photo'], 'variant_groups' => ['product', 'variant group'],
        'categories' => ['product', 'category'], 'brands' => ['product', 'brand'], 'units_of_measure' => ['product', 'unit'],
        'customers' => ['customer', 'customer'], 'customer_groups' => ['customer', 'customer group'],
        'suppliers' => ['supplier', 'supplier'], 'supplier_categories' => ['supplier', 'supplier category'],
        'supplier_payments' => ['supplier', 'supplier payment'], 'accounts' => ['account', 'account'],
        'transactions' => ['account', 'account entry'], 'reconciliations' => ['account', 'account reconciliation'],
        'installment_payments' => ['due', 'instalment payment'], 'installments' => ['due', 'instalment plan'],
        'stock_items' => ['stock', 'stock unit'], 'purchases' => ['purchase', 'purchase'],
        'purchase_returns' => ['purchase', 'supplier return'], 'sales' => ['sale', 'sale'], 'expenses' => ['expense', 'expense'],
        'shops' => ['shop', 'shop'], 'shop_settings' => ['settings', 'shop settings'], 'store_settings' => ['settings', 'business settings'],
        'sms_settings' => ['settings', 'SMS settings'], 'sms_templates' => ['settings', 'SMS template'],
        'sms_automation_rules' => ['settings', 'SMS rule'], 'print_templates' => ['settings', 'print layout'],
        'user_shop_roles' => ['staff', 'staff role'], 'user_permissions' => ['staff', 'staff permissions'],
        'shop_role_templates' => ['staff', 'role template'], 'profiles' => ['staff', 'profile'],
    ];

    private const LEDGER_TYPES = [
        'deposit' => 'Amanat deposit', 'withdraw' => 'Amanat withdrawal', 'expense' => 'Amanat expense',
        'hawlat_given' => 'Hawlat given', 'hawlat_received' => 'Hawlat received', 'adjustment' => 'Adjustment',
    ];

    /** Never written into the history. */
    private const PRIVATE_FIELDS = ['password', 'nid', 'account_number', 'api_key', 'api_secret', 'secret', 'token'];

    private const QUIET_FIELDS = ['updated_at', 'created_at', 'last_login_at', 'current_balance', 'password_changed_at'];

    public function __construct(private QueryExecutor $executor) {}

    /** What has to be read before the action removes or changes it. */
    public function beforeAction(string $name, array $args): ?object
    {
        return $this->quietly(function () use ($name, $args) {
            [, , $table, $key] = self::ACTIONS[$name] ?? [null, null, null, null];
            $id = $key && ! str_starts_with($key, 'data') ? $this->arg($args, $key) : null;

            return $table && is_string($id) ? DB::table($table)->where('id', $id)->first() : null;
        });
    }

    public function action(?string $uid, string $name, array $args, mixed $data, ?object $before): void
    {
        $this->quietly(function () use ($uid, $name, $args, $data, $before) {
            if ($name === 'atomic_batch') {
                return $this->batch($uid, (array) ($this->arg($args, 'ops') ?? []), (array) $data);
            }
            if (! isset(self::ACTIONS[$name]) || ($name === 'repair_imei_integrity' && ($data['dry_run'] ?? true))) {
                return;
            }

            [$category, $label, $table, $key, $amountArg] = self::ACTIONS[$name];
            $id = match (true) {
                $key === null => null,
                $key === 'data' => is_string($data) ? $data : null,
                str_starts_with($key, 'data.') => data_get($data, substr($key, 5)),
                default => $this->arg($args, $key),
            };
            $row = $table && is_string($id) ? (DB::table($table)->where('id', $id)->first() ?? $before) : $before;
            [$what, $amount] = $row ? $this->describe($table, $row) : ['', null];

            if ($name === 'post_cash_transaction') {
                $label = Str::headline((string) $this->arg($args, 'kind'));
            }
            if ($amountArg !== null) {
                $amount = (float) $this->arg($args, $amountArg);
            }

            $extra = [];
            if ($name === 'inv_adjust_stock') {
                $extra[] = ($this->arg($args, 'direction') === 'out' ? '−' : '+').(int) $this->arg($args, 'quantity');
            }
            if ($name === 'inv_set_opening_stock' || $name === 'set_stock_expiry') {
                $extra[] = 'qty '.(int) $this->arg($args, 'quantity');
            }
            if ($table === 'expenses' && $row && ! $this->arg($args, 'reason') && ! empty($row->note)) {
                $args['_note'] = $row->note;
            }
            foreach (['reason', 'note'] as $text) {
                if (is_string($v = $this->arg($args, $text)) && trim($v) !== '') {
                    $extra[] = $v;
                    break;
                }
            }

            $shop = $row->shop_id ?? ($table === 'shops' ? $id : null);
            if ($table === 'stock_transfers' && $row) {
                $sending = $name === 'send_stock_transfer'
                    || ($name === 'cancel_stock_transfer' && \App\Services\Authz::requestedShop($uid) !== $row->to_shop_id);
                $shop = $sending ? $row->from_shop_id : $row->to_shop_id;
                $what = $row->transfer_no.' · '.DB::table('shops')->where('id', $row->from_shop_id)->value('name')
                    .' → '.DB::table('shops')->where('id', $row->to_shop_id)->value('name').' · '.$row->total_qty.' unit(s)';
            }

            $this->write($uid, $shop, $category, $label, $what, $extra, $amount, $table, is_string($id) ? $id : null);
        });
    }

    /** Rows an update or delete is about to touch, seen with the caller's own access. */
    public function beforeQuery(array $spec): array
    {
        return $this->quietly(function () use ($spec) {
            if (! in_array($spec['action'], ['update', 'delete', 'upsert'], true) || ! isset(self::TABLES[$spec['table']])) {
                return [];
            }
            if ($spec['action'] === 'upsert') {
                return [];
            }
            $result = $this->executor->run(['table' => $spec['table'], 'action' => 'select', 'select' => '*',
                'filters' => $spec['filters'] ?? [], 'or' => $spec['or'] ?? null, 'limit' => 20]);

            return array_values(array_map(fn ($r) => (array) $r, (array) ($result['data'] ?? [])));
        }) ?? [];
    }

    public function query(?string $uid, array $spec, array $result, array $before): void
    {
        $this->quietly(function () use ($uid, $spec, $result, $before) {
            $table = $spec['table'];
            $action = $spec['action'];
            if ($action === 'select' || ! isset(self::TABLES[$table]) || ($action === 'insert' && str_ends_with($table, 'settings'))) {
                return;
            }
            [$category, $noun] = self::TABLES[$table];
            $payload = (array) ($spec['payload'] ?? []);
            $payloads = array_is_list($payload) ? $payload : [$payload];

            if ($action === 'insert' || $action === 'upsert') {
                $returned = $result['data'] ?? null;
                $returned = is_array($returned) && array_is_list($returned) ? ($returned[0] ?? null) : $returned;
                $row = (object) array_merge((array) ($payloads[0] ?? []), (array) $returned);
                $count = count($payloads);
                $label = ($action === 'insert' ? 'Added ' : 'Saved ').($count > 1 ? "$count {$noun}s" : $noun);
                $changes = [];
            } else {
                if ($before === []) {
                    return;
                }
                $row = (object) $before[0];
                $count = count($before);
                $changes = $action === 'update' ? $this->changes($before[0], (array) ($payloads[0] ?? [])) : [];
                if ($action === 'update' && $changes === []) {
                    return;
                }
                $label = ($action === 'delete' ? 'Deleted ' : 'Edited ').($count > 1 ? "$count {$noun}s" : $noun);
            }

            [$what, $amount] = $this->describe($table, $row);
            $this->write($uid, $row->shop_id ?? ($table === 'shops' ? ($row->id ?? null) : null), $category, $label, $what,
                $changes, $action === 'update' ? null : $amount, $table, $row->id ?? null);
        });
    }

    /** Several writes saved together read as one action. */
    private function batch(?string $uid, array $ops, array $rows): void
    {
        $tables = array_column($ops, 'table');
        $main = null;
        foreach (['supplier_payments', 'installment_payments', 'reconciliations'] as $preferred) {
            $main ??= in_array($preferred, $tables, true) ? array_search($preferred, $tables, true) : null;
        }
        $isTransfer = ($ops[0]['payload']['reference_type'] ?? null) === 'transfer_out';
        $main ??= 0;
        $table = $tables[$main] ?? null;
        if (! isset(self::TABLES[$table])) {
            return;
        }
        $row = (object) array_merge((array) ($ops[$main]['payload'] ?? []), (array) ($rows[$main] ?? []));
        [$what, $amount] = $this->describe($table, $row);
        [$category, $noun] = self::TABLES[$table];
        $label = $isTransfer ? 'Transfer between accounts' : (($ops[$main]['action'] ?? 'insert') === 'update' ? 'Edited ' : 'Added ').$noun;

        if ($isTransfer && isset($ops[1]['payload']['account_id'])) {
            $what .= ' → '.DB::table('accounts')->where('id', $ops[1]['payload']['account_id'])->value('name');
        }

        $this->write($uid, $row->shop_id ?? null, $category, $label, $what, [], $amount, $table, $row->id ?? null);
    }

    /** @return array{0:string, 1:?float} a short description of the record and its amount */
    private function describe(string $table, object $r): array
    {
        $name = fn (string $t, $id, string $col = 'name') => $id ? (string) DB::table($t)->where('id', $id)->value($col) : '';
        $join = fn (...$parts) => implode(' · ', array_filter(array_map(fn ($p) => trim((string) $p), $parts), fn ($p) => $p !== ''));
        $money = fn ($v) => $v === null ? null : (float) $v;

        return match ($table) {
            'sales' => [$join($r->invoice_no ?? '', $name('customers', $r->customer_id ?? null)), $money($r->total_amount ?? null)],
            'purchases' => [$join($r->invoice_no ?? $r->reference_no ?? '', $name('suppliers', $r->supplier_id ?? null)), $money($r->total_amount ?? null)],
            'purchase_returns' => [$join($r->return_number ?? '', $name('suppliers', $r->supplier_id ?? null)), $money($r->return_value ?? $r->total_amount ?? null)],
            'returns' => [$join(! empty($r->business_return_no) ? 'RET-'.str_pad((string) $r->business_return_no, 4, '0', STR_PAD_LEFT) : ($r->return_no ?? ''), $name('sales', $r->sale_id ?? null, 'invoice_no')), $money($r->total_return_value ?? null)],
            'expenses' => [(string) ($r->category ?? ''), $money($r->amount ?? null)],
            'transactions' => [$join(Str::headline((string) ($r->reference_type ?? '')), $name('accounts', $r->account_id ?? null)), $money($r->amount ?? null)],
            'due_collections', 'installment_payments' => [$name('accounts', $r->account_id ?? null), $money($r->amount ?? null)],
            'supplier_payments' => [$join($name('suppliers', $r->supplier_id ?? null), $name('accounts', $r->account_id ?? null)), $money($r->amount ?? null)],
            'reconciliations' => [$name('accounts', $r->account_id ?? null), null],
            'personal_ledger_transactions' => [$join(self::LEDGER_TYPES[$r->transaction_type ?? ''] ?? '', $name('personal_ledger_people', $r->person_id ?? null)), $money($r->amount ?? null)],
            'stock_items' => [$join($name('products', $r->product_id ?? null), $r->imei1 ?? $r->serial_number ?? $r->barcode ?? ''), null],
            'service_jobs' => [$join($r->job_no ?? '', $r->customer_name ?? '', $r->device ?? ''), null],
            'warranty_claims' => [$join($r->claim_no ?? '', $r->customer_name ?? '', Str::headline((string) ($r->status ?? ''))), null],
            'user_shop_roles' => [$join($this->userName($r->user_id ?? null), Str::headline((string) ($r->role ?? ''))), null],
            'user_permissions' => [$join($this->userName($r->user_id ?? null), $r->permission ?? $r->permission_key ?? ''), null],
            'profiles' => [(string) ($r->full_name ?? $r->email ?? ''), null],
            'product_variants', 'product_images' => [$name('products', $r->product_id ?? null), null],
            default => [(string) ($r->name ?? $r->shop_name ?? $r->title ?? ''), null],
        };
    }

    private function userName(?string $id): string
    {
        return $id ? (string) DB::table('profiles')->where('user_id', $id)->value('full_name') : '';
    }

    /** "selling price 1500 → 1600" for the fields an edit really changed. */
    private function changes(array $old, array $new): array
    {
        $out = [];
        foreach ($new as $field => $value) {
            if (in_array($field, self::QUIET_FIELDS, true) || ! array_key_exists($field, $old)) {
                continue;
            }
            $was = $old[$field];
            $same = is_numeric($was) && is_numeric($value) ? (float) $was === (float) $value
                : (is_bool($value) || is_bool($was) ? (bool) $was === (bool) $value
                : (is_array($value) || is_array($was) ? json_encode($was) === json_encode($value) : (string) $was === (string) $value));
            if ($same) {
                continue;
            }
            $label = str_replace('_', ' ', $field);
            $hide = in_array($field, self::PRIVATE_FIELDS, true) || is_array($value) || is_array($was)
                || Str::isUuid((string) $value) || Str::isUuid((string) $was);
            $out[] = $hide ? "$label changed" : $label.' '.Str::limit((string) ($was ?? '—'), 30).' → '.Str::limit((string) ($value ?? '—'), 30);
            if (count($out) === 4) {
                break;
            }
        }

        return $out;
    }

    /** Actions that do not go through the data API (staff, shops, sign-in). */
    public function event(?string $uid, ?string $shopId, string $category, string $label, string $what = ''): void
    {
        $this->quietly(fn () => $this->write($uid, $shopId, $category, $label, $what, [], null, null, null));
    }

    private function write(?string $uid, ?string $shopId, string $category, string $label, string $what, array $extra, ?float $amount, ?string $entity, ?string $entityId): void
    {
        if (! $uid) {
            return;
        }
        $summary = implode(' · ', array_filter([$label, $what, implode(', ', $extra)], fn ($p) => $p !== ''));

        DB::table('activity_logs')->insert([
            'id' => (string) Str::uuid(),
            // '' means the action belongs to no shop, such as the owner signing in.
            'shop_id' => $shopId === '' ? null : ($shopId ?? Authz::currentShopId($uid)),
            'user_id' => $uid,
            'category' => $category,
            'summary' => Str::limit($summary, 480),
            'amount' => $amount,
            'entity_type' => $entity,
            'entity_id' => $entityId,
            'created_at' => now(),
        ]);
    }

    private function arg(array $args, string $key): mixed
    {
        $payload = $args['_payload'] ?? $args['payload'] ?? [];

        return $args['p_'.$key] ?? $args['_'.$key] ?? $args[$key] ?? (is_array($payload) ? ($payload[$key] ?? null) : null);
    }

    private function quietly(callable $record): mixed
    {
        try {
            return $record();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
