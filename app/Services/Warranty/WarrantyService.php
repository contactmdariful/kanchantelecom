<?php

namespace App\Services\Warranty;

use App\Models\StockItem;
use App\Models\Transaction;
use App\Models\WarrantyClaim;
use App\Services\Authz;
use App\Services\BdDate;
use App\Services\Finance\PostExpenseService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Company warranty claims. The warranty runs from the sale date for the
 * number of months set on the product; physically damaged or expired items
 * cannot be claimed.
 *
 * service_pending (at the shop) -> sent_to_service (at the company)
 *   -> received_from_service (ready to hand over) -> delivered
 */
class WarrantyService
{
    private const OPEN = ['service_pending', 'sent_to_service', 'received_from_service', 'pending', 'approved'];

    private function shop(?string $uid): string
    {
        $shopId = Authz::assertActiveShop($uid);
        if (! Authz::hasAnyRole($uid, $shopId)) {
            throw new AuthorizationException('Not authorized');
        }

        return $shopId;
    }

    /** Sold lines of products that carry a warranty. Empty query lists all of them. */
    public function search(?string $uid, string $query = ''): array
    {
        return $this->lines($this->shop($uid), trim($query));
    }

    private function lines(string $shopId, string $q = '', ?string $saleItemId = null): array
    {
        $rows = DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->join('products as p', 'p.id', '=', 'si.product_id')
            ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
            ->leftJoin('stock_items as u', 'u.id', '=', 'si.stock_item_id')
            ->where('s.shop_id', $shopId)
            ->whereNotIn('s.status', ['cancelled', 'draft'])
            ->where('p.warranty_duration_months', '>', 0)
            ->when($saleItemId, fn ($b) => $b->where('si.id', $saleItemId))
            ->when($q !== '', function ($b) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $b->where(function ($w) use ($like) {
                    foreach (['s.invoice_no', 's.business_invoice_no', 'c.name', 'c.phone', 'p.name', 'u.imei1', 'u.imei2', 'u.serial_number', 'u.barcode'] as $col) {
                        $w->orWhere($col, 'like', $like);
                    }
                });
            })
            ->orderByDesc('s.date')->orderByDesc('s.created_at')->orderBy('si.id')
            ->limit(2000)
            ->get([
                'si.id as sale_item_id', 'si.sale_id', 'si.quantity', 'si.stock_item_id', 's.invoice_no', 's.business_invoice_no',
                's.date as sale_date', 's.customer_id', 'c.name as customer_name', 'c.phone as customer_phone', 'c.is_system',
                'p.id as product_id', 'p.name as product_name', 'p.item_code', 'p.warranty_duration_months as months',
                'u.imei1', 'u.serial_number', 'u.barcode',
            ]);

        $ids = $rows->pluck('sale_item_id')->all();
        $returned = DB::table('return_items as ri')->join('returns as r', 'r.id', '=', 'ri.return_id')
            ->whereIn('ri.sale_item_id', $ids)
            ->where(fn ($w) => $w->whereNull('r.is_deleted')->orWhere('r.is_deleted', false))
            ->whereNotIn('r.status', ['voided', 'cancelled'])
            ->groupBy('ri.sale_item_id')->selectRaw('ri.sale_item_id, sum(ri.quantity) as n')->pluck('n', 'sale_item_id');
        $claims = DB::table('warranty_claims')->whereIn('sale_item_id', $ids)->where('status', '!=', 'cancelled')
            ->orderBy('created_at')->get(['sale_item_id', 'status', 'claim_no', 'replacement_stock_item_id'])->groupBy('sale_item_id');

        $today = Carbon::parse(BdDate::today());

        return $rows->map(function ($r) use ($returned, $claims, $today) {
            $mine = $claims->get($r->sale_item_id, collect());
            $open = $mine->whereIn('status', self::OPEN);
            $expiry = Carbon::parse(substr($r->sale_date, 0, 10))->addMonthsNoOverflow((int) $r->months);
            $daysLeft = (int) round($today->diffInDays($expiry, false));
            $back = (int) ($returned[$r->sale_item_id] ?? 0);
            $reason = match (true) {
                $daysLeft < 0 => 'Warranty expired',
                (int) $r->quantity - $back <= 0 => 'Item was returned',
                (int) $r->quantity - $back - $open->count() <= 0 => 'A claim is already open ('.$open->last()->claim_no.')',
                default => null,
            };

            // A unit swapped on an earlier claim is the one the customer now holds.
            $unit = $r->stock_item_id;
            $identifier = $r->imei1 ?: ($r->serial_number ?: $r->barcode);
            $swap = (int) $r->quantity === 1 ? $mine->pluck('replacement_stock_item_id')->filter()->last() : null;
            if ($swap && ($n = DB::table('stock_items')->where('id', $swap)->first())) {
                $unit = $n->id;
                $identifier = $n->imei1 ?: ($n->serial_number ?: $n->barcode);
            }
            $walkIn = (bool) $r->is_system;

            return [
                'sale_item_id' => $r->sale_item_id, 'sale_id' => $r->sale_id, 'invoice_no' => $r->invoice_no,
                'business_invoice_no' => $r->business_invoice_no, 'sale_date' => substr($r->sale_date, 0, 10),
                'customer_id' => $r->customer_id, 'customer_name' => $walkIn ? '' : (string) $r->customer_name,
                'customer_phone' => $walkIn ? '' : (string) $r->customer_phone,
                'product_id' => $r->product_id, 'product_name' => $r->product_name, 'item_code' => $r->item_code, 'months' => (int) $r->months,
                'quantity' => (int) $r->quantity, 'stock_item_id' => $unit, 'identifier' => $identifier,
                'expiry_date' => $expiry->toDateString(), 'days_left' => $daysLeft,
                'can_claim' => $reason === null, 'reason' => $reason,
            ];
        })->all();
    }

    /** The supplier the sold unit was bought from, if known. */
    public function supplierFor(?string $uid, string $stockItemId): array
    {
        $shopId = $this->shop($uid);
        $row = DB::table('stock_items as u')->join('purchases as pu', 'pu.id', '=', 'u.purchase_id')
            ->join('suppliers as s', 's.id', '=', 'pu.supplier_id')
            ->where('u.id', $stockItemId)->where('u.shop_id', $shopId)->first(['s.id', 's.name']);

        return ['supplier_id' => $row->id ?? null, 'supplier_name' => $row->name ?? null];
    }

    public function create(?string $uid, array $in): array
    {
        $shopId = $this->shop($uid);
        $issue = trim((string) ($in['issue_description'] ?? ''));
        $name = trim((string) ($in['customer_name'] ?? ''));
        $phone = trim((string) ($in['customer_phone'] ?? ''));
        if ($issue === '') {
            throw new \RuntimeException('Describe the problem');
        }
        if ($name === '' || $phone === '') {
            throw new \RuntimeException('Customer name and mobile number are required');
        }
        if (! empty($in['physical_damage'])) {
            throw new \RuntimeException('Physically damaged items are not covered by warranty');
        }

        return DB::transaction(function () use ($uid, $shopId, $in, $issue, $name, $phone) {
            // One claim at a time per shop keeps numbering and slot checks safe.
            DB::table('shops')->where('id', $shopId)->lockForUpdate()->first();
            $line = $this->lines($shopId, '', (string) ($in['sale_item_id'] ?? ''))[0] ?? null;
            if (! $line) {
                throw new \RuntimeException('This product has no warranty or the sale was not found');
            }
            if (! $line['can_claim']) {
                throw new \RuntimeException($line['reason']);
            }

            $last = DB::table('warranty_claims')->where('shop_id', $shopId)->where('claim_no', 'like', 'WC-%')
                ->pluck('claim_no')->map(fn ($n) => (int) substr($n, 3))->max() ?? 0;

            $claim = WarrantyClaim::create([
                'shop_id' => $shopId, 'claim_no' => 'WC-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT),
                'sale_id' => $line['sale_id'], 'sale_item_id' => $line['sale_item_id'], 'product_id' => $line['product_id'],
                'stock_item_id' => $line['stock_item_id'], 'customer_id' => $line['customer_id'],
                'customer_name' => $name, 'customer_phone' => $phone, 'claim_date' => BdDate::today(),
                'issue_description' => $issue, 'status' => 'service_pending',
                'condition_note' => $this->text($in, 'condition_note'), 'accessories' => $this->text($in, 'accessories'),
                'promised_date' => $this->text($in, 'promised_date'), 'notes' => $this->text($in, 'notes'),
                'created_by' => $uid, 'history' => [$this->event($uid, 'service_pending', $issue)],
            ]);
            $this->unitStatus($line['stock_item_id'], 'sold', 'service_pending');

            return ['claim_id' => $claim->id, 'claim_no' => $claim->claim_no];
        });
    }

    public function advance(?string $uid, array $in): array
    {
        $shopId = $this->shop($uid);
        $action = (string) ($in['action'] ?? '');

        return DB::transaction(function () use ($uid, $shopId, $in, $action) {
            $claim = WarrantyClaim::withoutGlobalScopes()->where('id', (string) ($in['claim_id'] ?? ''))
                ->where('shop_id', $shopId)->lockForUpdate()->first();
            if (! $claim) {
                throw new \RuntimeException('Claim not found');
            }
            $expect = ['send' => 'service_pending', 'receive' => 'sent_to_service', 'deliver' => 'received_from_service', 'cancel' => 'service_pending'][$action] ?? null;
            if ($expect === null) {
                throw new \RuntimeException('Unknown action');
            }
            if ($claim->status !== $expect) {
                throw new \RuntimeException('This claim has already moved on. Refresh the page.');
            }
            $note = match ($action) {
                'send' => $this->send($claim, $in),
                'receive' => $this->receive($uid, $claim, $in),
                'deliver' => $this->deliver($uid, $claim, $in),
                'cancel' => $this->cancel($claim),
            };
            $claim->history = array_merge($claim->history ?? [], [$this->event($uid, $claim->status, $note)]);
            $claim->save();

            return ['claim_id' => $claim->id, 'status' => $claim->status];
        });
    }

    private function send(WarrantyClaim $claim, array $in): string
    {
        $company = $this->text($in, 'service_center');
        if (! $company) {
            throw new \RuntimeException('Enter the company or service center');
        }
        $claim->fill([
            'status' => 'sent_to_service', 'service_center' => $company, 'supplier_id' => $this->text($in, 'supplier_id'),
            'sent_date' => $this->text($in, 'sent_date') ?: BdDate::today(),
            'company_reference' => $this->text($in, 'company_reference'), 'expected_date' => $this->text($in, 'expected_date'),
        ]);

        return "Sent to {$company}";
    }

    private function receive(string $uid, WarrantyClaim $claim, array $in): string
    {
        $outcome = (string) ($in['outcome'] ?? '');
        if (! in_array($outcome, ['repaired', 'replaced', 'rejected'], true)) {
            throw new \RuntimeException('Select what the company did');
        }
        $resolution = $this->text($in, 'resolution');
        if ($outcome === 'rejected' && ! $resolution) {
            throw new \RuntimeException('Write why the company rejected it');
        }
        $company = max(0, (float) ($in['company_charge'] ?? 0));
        $customer = max(0, (float) ($in['customer_charge'] ?? 0));
        if ($company > 0) {
            if (! $this->text($in, 'account_id')) {
                throw new \RuntimeException('Select the account the company charge is paid from');
            }
            app(PostExpenseService::class)->run($uid, [
                'category' => 'Warranty Service', 'amount' => $company, 'account_id' => $in['account_id'],
                'note' => "Warranty claim {$claim->claim_no}",
            ]);
        }
        $claim->fill([
            'status' => 'received_from_service', 'outcome' => $outcome, 'resolution' => $resolution,
            'replacement_note' => $this->text($in, 'replacement_note'), 'company_charge' => $company,
            'customer_charge' => $customer, 'repair_cost' => $company,
            'received_date' => $this->text($in, 'received_date') ?: BdDate::today(),
        ]);

        return ucfirst($outcome).($resolution ? ": {$resolution}" : '');
    }

    private function deliver(string $uid, WarrantyClaim $claim, array $in): string
    {
        $charge = (float) $claim->customer_charge;
        if ($charge > 0) {
            $account = DB::table('accounts')->where('id', (string) ($in['account_id'] ?? ''))->where('shop_id', $claim->shop_id)->first();
            if (! $account) {
                throw new \RuntimeException('Select the account that receives the service charge');
            }
            Transaction::create([
                'shop_id' => $claim->shop_id, 'account_id' => $account->id, 'type' => 'credit', 'amount' => $charge,
                'reference_type' => 'warranty', 'reference_id' => $claim->id,
                'description' => "Warranty service charge {$claim->claim_no}", 'date' => BdDate::today(), 'created_by' => $uid,
            ]);
        }

        $replacement = $this->text($in, 'replacement_stock_item_id');
        if ($replacement) {
            $new = StockItem::withoutGlobalScopes()->where('id', $replacement)->where('shop_id', $claim->shop_id)->lockForUpdate()->first();
            if (! $new || $new->status !== 'in_stock' || $new->product_id !== $claim->product_id) {
                throw new \RuntimeException('That replacement unit is not in stock for this product');
            }
            $new->forceFill(['status' => 'sold', 'sale_id' => $claim->sale_id])->save();
            // The faulty unit stays out of sellable stock.
            $this->unitStatus($claim->stock_item_id, 'service_pending', 'damaged');
            $claim->replacement_stock_item_id = $replacement;
            $claim->outcome = 'replaced';
        } else {
            $this->unitStatus($claim->stock_item_id, 'service_pending', 'sold');
        }
        $claim->fill(['status' => 'delivered', 'delivered_date' => BdDate::today(), 'resolved_date' => BdDate::today()]);

        return 'Handed to the customer';
    }

    private function cancel(WarrantyClaim $claim): string
    {
        $this->unitStatus($claim->stock_item_id, 'service_pending', 'sold');
        $claim->status = 'cancelled';

        return 'Claim cancelled';
    }

    private function unitStatus(?string $id, string $from, string $to): void
    {
        if (! $id) {
            return;
        }
        $unit = StockItem::withoutGlobalScopes()->where('id', $id)->lockForUpdate()->first();
        if ($unit && $unit->status === $from) {
            $unit->status = $to;
            $unit->save();
        }
    }

    private function text(array $in, string $key): ?string
    {
        $v = trim((string) ($in[$key] ?? ''));

        return $v === '' ? null : $v;
    }

    private function event(?string $uid, string $status, string $note): array
    {
        return [
            'at' => now('Asia/Dhaka')->toIso8601String(), 'status' => $status, 'note' => $note,
            'by' => DB::table('profiles')->where('user_id', $uid)->value('full_name'),
        ];
    }
}
