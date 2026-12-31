<?php

namespace App\Services\Service;

use App\Models\Customer;
use App\Models\Due;
use App\Models\InventoryMovement;
use App\Models\Sale;
use App\Models\StockItem;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\BdDate;
use App\Services\Sales\CompletePosSaleService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Mobile / device servicing: intake, repair progress, parts used from stock,
 * money and delivery.
 *
 * received, checking, waiting_approval, waiting_parts, repairing, hold
 *   -> ready (repaired) | not_repaired (waiting to be collected as it is)
 *   -> delivered | returned          (or cancelled)
 *
 * Nothing is ever deleted: every change is a line in the job's history.
 * The money at delivery goes through the ordinary sale path, so accounts,
 * dues and profit reports need no special cases.
 */
class ServiceJobService
{
    public const STATUSES = ['received', 'checking', 'waiting_approval', 'waiting_parts', 'repairing', 'hold', 'ready', 'not_repaired'];

    public const CLOSED = ['delivered', 'returned', 'cancelled'];

    public function __construct(private CompletePosSaleService $sales) {}

    /* ------------------------------------------------------------ access */

    public function isEnabled(string $shopId): bool
    {
        $row = DB::table('service_shop_settings')->where('shop_id', $shopId)->first();

        return $row === null || (bool) $row->enabled;
    }

    /** @return array{0:string,1:bool,2:bool} shop id, can use the desk, can manage */
    private function enter(?string $uid): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }
        $shopId = Authz::assertActiveShop($uid);
        if (! Authz::isShopMember($uid, $shopId) && ! Authz::isSuperAdmin($uid)) {
            throw new AuthorizationException('Not authorized');
        }
        if (! $this->isEnabled($shopId)) {
            throw new \RuntimeException('Servicing is switched off for this shop.');
        }
        $super = Authz::isSuperAdmin($uid);

        return [
            $shopId,
            $super || Authz::hasShopRole($uid, $shopId, ServiceAccess::DESK),
            $super || Authz::hasShopRole($uid, $shopId, ServiceAccess::MANAGE),
        ];
    }

    private function canRepair(string $uid, string $shopId): bool
    {
        return Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $shopId, [...ServiceAccess::DESK, 'technician']);
    }

    private function needRepair(string $uid, string $shopId): void
    {
        if (! $this->canRepair($uid, $shopId)) {
            throw new AuthorizationException('Your role cannot change service jobs.');
        }
    }

    private function needDesk(bool $desk): void
    {
        if (! $desk) {
            throw new AuthorizationException('Only the shop counter staff can do this.');
        }
    }

    /** What the screens need to know before showing anything. */
    public function status(?string $uid): array
    {
        $shopId = $uid ? Authz::currentShopId($uid) : null;
        if (! $shopId) {
            return ['enabled' => false, 'can_desk' => false, 'can_repair' => false, 'can_manage' => false];
        }
        $super = Authz::isSuperAdmin($uid);

        return [
            'enabled' => $this->isEnabled($shopId),
            'can_desk' => $super || Authz::hasShopRole($uid, $shopId, ServiceAccess::DESK),
            'can_repair' => $this->canRepair($uid, $shopId),
            'can_manage' => $super || Authz::hasShopRole($uid, $shopId, ServiceAccess::MANAGE),
        ];
    }

    /** Super admin: the switch for every shop. */
    public function shopSwitches(?string $uid): array
    {
        $this->ownerOnly($uid);
        $off = DB::table('service_shop_settings')->where('enabled', false)->pluck('shop_id')->flip();

        return DB::table('shops')->where('status', 'active')->orderBy('name')->get(['id', 'name'])
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'enabled' => ! $off->has($s->id)])->all();
    }

    /** Switching off hides the module; jobs, parts and money stay as they are. */
    public function setShopSwitch(?string $uid, string $shopId, bool $on): array
    {
        $this->ownerOnly($uid);
        if (! DB::table('shops')->where('id', $shopId)->exists()) {
            throw new \RuntimeException('Shop not found.');
        }
        DB::table('service_shop_settings')->updateOrInsert(['shop_id' => $shopId], ['enabled' => $on, 'updated_at' => $this->now()]);

        return ['ok' => true];
    }

    private function ownerOnly(?string $uid): void
    {
        if (! $uid || ! Authz::isSuperAdmin($uid)) {
            throw new AuthorizationException('Only the Super Admin can do this.');
        }
    }

    /* ------------------------------------------------------------ reading */

    public function technicians(?string $uid): array
    {
        [$shopId] = $this->enter($uid);

        return DB::table('user_shop_roles as r')->join('profiles as p', 'p.user_id', '=', 'r.user_id')
            ->where('r.shop_id', $shopId)->where('r.status', 'active')
            ->whereNotIn('p.status', ['suspended', 'disabled', 'inactive'])
            ->orderByRaw("r.role = 'technician' desc")->orderBy('p.full_name')
            ->get(['r.user_id', 'p.full_name', 'p.email', 'r.role'])
            ->unique('user_id')
            ->map(fn ($r) => ['user_id' => $r->user_id, 'name' => $r->full_name ?: $r->email, 'role' => $r->role])
            ->values()->all();
    }

    private function jobs(string $shopId)
    {
        return DB::table('service_jobs as j')
            ->leftJoin('profiles as t', 't.user_id', '=', 'j.technician_id')
            ->leftJoin('profiles as r', 'r.user_id', '=', 'j.received_by')
            ->leftJoin('sales as s', 's.id', '=', 'j.sale_id')
            ->where('j.shop_id', $shopId);
    }

    private function columns(): array
    {
        return ['j.*', 't.full_name as technician_name', 'r.full_name as received_by_name',
            's.business_invoice_no', 's.invoice_no as sale_invoice_no', 's.status as sale_status', 's.due_amount as sale_due'];
    }

    /** Money still held for open jobs: advances less refunds. */
    private function advances(array $jobIds): array
    {
        if (! $jobIds) {
            return [];
        }

        return DB::table('transactions')->whereIn('reference_id', $jobIds)
            ->whereIn('reference_type', ['service_advance', 'service_advance_refund'])
            ->where('status', 'active')->groupBy('reference_id')
            ->selectRaw("reference_id, sum(case when type = 'credit' then amount else -amount end) as total")
            ->pluck('total', 'reference_id')->map(fn ($v) => round((float) $v, 2))->all();
    }

    private function present(object $j, array $advances): array
    {
        $closed = in_array($j->status, self::CLOSED, true);
        $advance = $closed ? (float) $j->advance_total : (float) ($advances[$j->id] ?? 0);

        return [
            'id' => $j->id, 'job_no' => $j->job_no, 'status' => $j->status, 'status_note' => $j->status_note,
            'customer_id' => $j->customer_id, 'customer_name' => $j->customer_name,
            'customer_phone' => $j->customer_phone, 'customer_address' => $j->customer_address,
            'device' => $j->device, 'imei' => $j->imei, 'problem' => $j->problem,
            'accessories' => $j->accessories, 'shelf' => $j->shelf,
            'price' => (float) $j->price, 'advance' => $advance,
            'final_price' => $j->final_price === null ? null : (float) $j->final_price,
            'promised_at' => $j->promised_at, 'created_at' => $j->created_at, 'closed_at' => $j->closed_at,
            'overdue' => ! $closed && ! in_array($j->status, ['ready', 'not_repaired'], true)
                && $j->promised_at !== null && $j->promised_at < $this->now(),
            'technician_id' => $j->technician_id, 'technician_name' => $j->technician_name,
            'received_by_name' => $j->received_by_name,
            'sale_id' => $j->sale_id, 'invoice_no' => $j->business_invoice_no ?: $j->sale_invoice_no,
            'sale_cancelled' => $j->sale_status === 'cancelled',
            'due' => $j->sale_id && $j->sale_status !== 'cancelled' ? (float) $j->sale_due : 0.0,
            'track_token' => $j->track_token,
            'status_since' => $j->status_since ?: $j->created_at, 'ready_at' => $j->ready_at,
            'informed_at' => $j->informed_at, 'pickup_on' => $j->pickup_on,
        ];
    }

    /**
     * view: open | ready | closed | all. A search looks through every job,
     * whatever the view, so a lost slip can always be found by phone.
     */
    public function list(?string $uid, array $in): array
    {
        [$shopId] = $this->enter($uid);
        $view = (string) ($in['view'] ?? 'open');
        $q = trim((string) ($in['search'] ?? ''));
        $mine = (bool) ($in['mine'] ?? false);
        $limit = min(max((int) ($in['limit'] ?? 300), 1), 500);

        $query = $this->jobs($shopId);
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $digits = preg_replace('/\D/', '', $q);
            $query->where(function ($w) use ($like, $digits) {
                foreach (['j.job_no', 'j.customer_name', 'j.customer_phone', 'j.device', 'j.imei', 'j.shelf'] as $col) {
                    $w->orWhere($col, 'like', $like);
                }
                if (strlen($digits) >= 6) {
                    $w->orWhere('j.customer_phone', 'like', '%'.substr($digits, -10).'%');
                }
            });
        } else {
            match ($view) {
                'open' => $query->whereNotIn('j.status', self::CLOSED),
                'ready' => $query->whereIn('j.status', ['ready', 'not_repaired']),
                'closed' => $query->whereIn('j.status', self::CLOSED),
                default => null,
            };
        }
        if ($mine) {
            $query->where('j.technician_id', $uid);
        }

        if ($q === '' && in_array($view, ['open', 'ready'], true)) {
            // Promised soonest first; jobs with no promised time after them.
            $query->orderByRaw('j.promised_at is null')->orderBy('j.promised_at')->orderBy('j.job_seq');
        } else {
            $query->orderByDesc('j.job_seq');
        }

        $rows = $query->limit($limit)->get($this->columns());
        $advances = $this->advances($rows->pluck('id')->all());

        $counts = DB::table('service_jobs')->where('shop_id', $shopId)->whereNotIn('status', self::CLOSED)
            ->selectRaw("count(*) as open, sum(status in ('ready','not_repaired')) as ready, sum(status = 'hold') as hold,
                sum(status not in ('ready','not_repaired') and promised_at is not null and promised_at < ?) as overdue", [$this->now()])
            ->first();

        return [
            'jobs' => $rows->map(fn ($j) => $this->present($j, $advances))->all(),
            'counts' => ['open' => (int) $counts->open, 'ready' => (int) $counts->ready, 'hold' => (int) $counts->hold, 'overdue' => (int) $counts->overdue],
        ];
    }

    public function get(?string $uid, string $jobId): array
    {
        [$shopId, $desk, $manage] = $this->enter($uid);
        $repair = $this->canRepair($uid, $shopId);
        $j = $this->jobs($shopId)->where('j.id', $jobId)->first($this->columns());
        if (! $j) {
            throw new \RuntimeException('Job not found.');
        }

        $events = DB::table('service_job_events as e')->leftJoin('profiles as p', 'p.user_id', '=', 'e.user_id')
            ->where('e.job_id', $jobId)->orderByDesc('e.seq')
            ->get(['e.id', 'e.type', 'e.status', 'e.note', 'e.amount', 'e.created_at', 'p.full_name as user_name']);

        $parts = DB::table('service_job_parts')->where('job_id', $jobId)->whereNull('removed_at')->orderBy('created_at')->orderBy('id')->get()
            ->map(function ($p) use ($manage) {
                $row = ['id' => $p->id, 'name' => $p->name, 'created_at' => $p->created_at];

                return $manage ? $row + ['unit_cost' => (float) $p->unit_cost] : $row;
            })->all();

        $extras = DB::table('service_job_extras')->where('job_id', $jobId)->whereNull('removed_at')->orderBy('created_at')->orderBy('id')->get()
            ->map(function ($x) use ($manage, $desk) {
                $row = ['id' => $x->id, 'name' => $x->name, 'paid_from_account' => $x->account_id !== null];

                return $manage || $desk ? $row + ['cost' => (float) $x->cost, 'charge' => (float) $x->charge] : $row;
            })->all();

        $photos = DB::table('service_job_photos')->where('job_id', $jobId)->orderBy('created_at')->orderBy('id')->get(['id', 'created_at', 'deleted_at']);
        $job = $this->present($j, $this->advances([$j->id]));
        if ($repair) {
            $job += ['lock_code' => $this->unlock($j->lock_code), 'lock_pattern' => $this->unlock($j->lock_pattern)];
        }

        return [
            'job' => $job,
            'photos' => $photos->whereNull('deleted_at')->map(fn ($p) => ['id' => $p->id, 'created_at' => $p->created_at])->values()->all(),
            'photos_removed' => $photos->whereNotNull('deleted_at')->count(),
            'events' => $events->map(fn ($e) => (array) $e + [])->all(),
            'parts' => $parts,
            'extras' => $extras,
            'extra_cost' => $manage ? (float) ($this->extraCosts([$jobId])[$jobId] ?? 0) : null,
            'parts_cost' => $manage ? (float) DB::table('service_job_parts')->where('job_id', $jobId)->whereNull('removed_at')->sum('unit_cost') : null,
        ];
    }

    /* ------------------------------------------------------------ intake */

    public function create(?string $uid, array $in): array
    {
        [$shopId, $desk] = $this->enter($uid);
        $this->needDesk($desk);

        $name = $this->text($in, 'customer_name', 150);
        $phone = $this->phone((string) ($in['customer_phone'] ?? ''));
        $address = $this->text($in, 'customer_address', 300);
        $device = $this->text($in, 'device', 150);
        $problem = $this->text($in, 'problem', 2000);
        $price = $this->money($in['price'] ?? 0, 'Price');
        $advance = $this->money($in['advance'] ?? 0, 'Advance');
        $promised = $this->dateTime($in['promised_at'] ?? null);
        $key = $this->text($in, 'client_key', 60) ?: null;
        $lock = $this->lock($in);

        if ($name === '') {
            throw new \RuntimeException('Enter the customer name.');
        }
        if ($device === '') {
            throw new \RuntimeException('Enter the phone / device model.');
        }
        if ($problem === '') {
            throw new \RuntimeException('Describe the problem.');
        }
        $technician = $this->technician($shopId, $in['technician_id'] ?? null);
        $account = $advance > 0 ? $this->account($shopId, $in['account_id'] ?? null) : null;

        return DB::transaction(function () use ($uid, $shopId, $in, $name, $phone, $address, $device, $problem, $price, $advance, $promised, $key, $technician, $account, $lock) {
            // One job number at a time per shop.
            DB::table('shops')->where('id', $shopId)->lockForUpdate()->first();

            // A second tap of the same form returns the job already made.
            if ($key && ($old = DB::table('service_jobs')->where('shop_id', $shopId)->where('client_key', $key)->first())) {
                return ['job_id' => $old->id, 'job_no' => $old->job_no, 'duplicate' => true];
            }

            $customer = $this->chosenCustomer($shopId, $in['customer_id'] ?? null, $phone, $address)
                ?? $this->customer($shopId, $name, $phone, $address);
            $seq = (int) DB::table('service_jobs')->where('shop_id', $shopId)->max('job_seq') + 1;
            $jobNo = 'SV-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $id = (string) Str::uuid();
            $now = $this->now();

            DB::table('service_jobs')->insert([
                'id' => $id, 'shop_id' => $shopId, 'job_seq' => $seq, 'job_no' => $jobNo,
                'customer_id' => $customer, 'customer_name' => $name, 'customer_phone' => $phone,
                'customer_address' => $address ?: null, 'device' => $device,
                'imei' => $this->text($in, 'imei', 40) ?: null, 'problem' => $problem,
                'accessories' => $this->text($in, 'accessories', 300) ?: null,
                'shelf' => $this->text($in, 'shelf', 40) ?: null,
                'price' => $price, 'promised_at' => $promised, 'status' => 'received',
                'technician_id' => $technician, 'client_key' => $key, 'received_by' => $uid,
                'created_at' => $now, 'updated_at' => $now, 'status_since' => $now,
                'track_token' => Str::random(20),
            ] + $lock);
            $this->event($shopId, $id, $uid, 'created', 'received', null, $price);

            if ($advance > 0) {
                $this->takeAdvance($shopId, $id, $jobNo, $uid, $account, $advance);
            }

            return ['job_id' => $id, 'job_no' => $jobNo];
        });
    }

    /** The details typed at intake can be corrected while the job is open. */
    public function update(?string $uid, array $in): array
    {
        [$shopId, $desk] = $this->enter($uid);
        $this->needDesk($desk);

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($shopId, $uid, $in) {
            $change = [];
            $said = [];
            $labels = ['customer_name' => 'Name', 'customer_address' => 'Address', 'device' => 'Model', 'imei' => 'IMEI',
                'problem' => 'Problem', 'accessories' => 'Accessories', 'shelf' => 'Shelf / box'];
            $required = ['customer_name', 'device', 'problem'];
            foreach ($labels as $field => $label) {
                if (! array_key_exists($field, $in)) {
                    continue;
                }
                $value = $this->text($in, $field, $field === 'problem' ? 2000 : ($field === 'imei' || $field === 'shelf' ? 40 : 150 + ($field === 'customer_address' || $field === 'accessories' ? 150 : 0)));
                if ($value === '' && in_array($field, $required, true)) {
                    throw new \RuntimeException("{$label} cannot be empty.");
                }
                if ($value !== (string) $job->{$field}) {
                    $change[$field] = $value === '' ? null : $value;
                    $said[] = "{$label}: ".($job->{$field} ?: '—').' → '.($value ?: '—');
                }
            }
            if (array_key_exists('customer_phone', $in)) {
                $phone = $this->phone((string) $in['customer_phone']);
                if ($phone !== $job->customer_phone) {
                    $change['customer_phone'] = $phone;
                    $change['customer_id'] = $this->customer($shopId, $change['customer_name'] ?? $job->customer_name, $phone,
                        (string) ($change['customer_address'] ?? $job->customer_address));
                    $said[] = "Phone: {$job->customer_phone} → {$phone}";
                }
            }
            if (array_key_exists('promised_at', $in)) {
                $promised = $this->dateTime($in['promised_at']);
                if ($promised !== $job->promised_at) {
                    $change['promised_at'] = $promised;
                    $said[] = 'Delivery time: '.($job->promised_at ? substr($job->promised_at, 0, 16) : '—').' → '.($promised ? substr($promised, 0, 16) : '—');
                }
            }
            // The lock itself is never written into the history.
            if ($lock = $this->lock($in)) {
                $old = [$this->unlock($job->lock_code), $this->unlock($job->lock_pattern)];
                $new = [
                    array_key_exists('lock_code', $lock) ? $this->unlock($lock['lock_code']) : $old[0],
                    array_key_exists('lock_pattern', $lock) ? $this->unlock($lock['lock_pattern']) : $old[1],
                ];
                if ($new !== $old) {
                    $change += $lock;
                    $said[] = 'Screen lock changed';
                }
            }
            if ($change) {
                DB::table('service_jobs')->where('id', $job->id)->update($change + ['updated_at' => $this->now()]);
                $this->event($shopId, $job->id, $uid, 'edited', null, implode("\n", $said));
            }

            return ['job_id' => $job->id];
        });
    }

    /* ------------------------------------------------------------ repair work */

    public function setStatus(?string $uid, array $in): array
    {
        [$shopId] = $this->enter($uid);
        $this->needRepair($uid, $shopId);
        $status = (string) ($in['status'] ?? '');
        $note = $this->text($in, 'note', 2000);
        if (! in_array($status, self::STATUSES, true)) {
            throw new \RuntimeException('Choose a status.');
        }
        if ($status === 'hold' && $note === '') {
            throw new \RuntimeException('Write why the job is on hold and what the customer said.');
        }
        if ($status === 'not_repaired' && $note === '') {
            throw new \RuntimeException('Write why it could not be repaired.');
        }

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($shopId, $uid, $status, $note) {
            if ($job->status === $status && $note === '') {
                return ['job_id' => $job->id, 'status' => $status, 'unchanged' => true];
            }
            $change = ['status' => $status, 'status_note' => $note ?: null, 'updated_at' => $this->now()];
            if ($job->status !== $status) {
                $change['status_since'] = $this->now();
                // Ready <-> not repaired keeps the waiting time; going back to work starts it again.
                $waiting = ['ready', 'not_repaired'];
                if (! in_array($status, $waiting, true)) {
                    $change += ['ready_at' => null, 'informed_at' => null, 'pickup_on' => null, 'reminded_at' => null, 'reminder_count' => 0];
                } elseif (! in_array($job->status, $waiting, true)) {
                    $change['ready_at'] = $this->now();
                }
            }
            // Whoever starts working on an unassigned job takes it.
            if (! $job->technician_id && in_array($status, ['checking', 'repairing'], true)
                && Authz::hasShopRole($uid, $shopId, ['technician']) && ! Authz::isSuperAdmin($uid)) {
                $change['technician_id'] = $uid;
            }
            DB::table('service_jobs')->where('id', $job->id)->update($change);
            $this->event($shopId, $job->id, $uid, 'status', $status, $note ?: null);

            return ['job_id' => $job->id, 'status' => $status, 'changed' => $job->status !== $status];
        });
    }

    public function addNote(?string $uid, array $in): array
    {
        [$shopId] = $this->enter($uid);
        $this->needRepair($uid, $shopId);
        $note = $this->text($in, 'note', 2000);
        if ($note === '') {
            throw new \RuntimeException('Write the note.');
        }
        $job = $this->find($shopId, (string) ($in['job_id'] ?? ''));
        $this->event($shopId, $job->id, $uid, 'note', null, $note);

        return ['job_id' => $job->id];
    }

    /**
     * A call to the customer. result: coming (with the day), informed, no_answer.
     * Only a call that reached them counts as informed.
     */
    public function logCall(?string $uid, array $in): array
    {
        [$shopId] = $this->enter($uid);
        $this->needRepair($uid, $shopId);
        $result = (string) ($in['result'] ?? '');
        $said = ['coming' => 'Customer will come', 'informed' => 'Customer informed', 'no_answer' => 'No answer'];
        if (! isset($said[$result])) {
            throw new \RuntimeException('Choose how the call went.');
        }
        $note = $this->text($in, 'note', 2000);
        $on = null;
        if ($result === 'coming') {
            $on = (string) ($in['coming_on'] ?? '');
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $on, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                throw new \RuntimeException('Choose the day the customer will come.');
            }
            if ($on < BdDate::today()) {
                throw new \RuntimeException('The day cannot be in the past.');
            }
        }

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($shopId, $uid, $result, $said, $note, $on) {
            $change = ['updated_at' => $this->now()];
            if ($result !== 'no_answer') {
                $change['informed_at'] = $this->now();
                $change['pickup_on'] = $on;
            }
            DB::table('service_jobs')->where('id', $job->id)->update($change);
            $line = $said[$result].($on ? ' on '.Carbon::parse($on)->format('d/m/Y') : '');
            $this->event($shopId, $job->id, $uid, 'call', null, trim($line."\n".$note));

            return ['job_id' => $job->id];
        });
    }

    public function assign(?string $uid, array $in): array
    {
        [$shopId] = $this->enter($uid);
        $this->needRepair($uid, $shopId);
        $technician = $this->technician($shopId, $in['technician_id'] ?? null);

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($shopId, $uid, $technician) {
            DB::table('service_jobs')->where('id', $job->id)->update(['technician_id' => $technician, 'updated_at' => $this->now()]);
            $name = $technician ? DB::table('profiles')->where('user_id', $technician)->value('full_name') : null;
            $this->event($shopId, $job->id, $uid, 'technician', null, $name ?: 'Unassigned');

            return ['job_id' => $job->id];
        });
    }

    /** A new price is only saved with what the customer agreed to. */
    public function setPrice(?string $uid, array $in): array
    {
        [$shopId] = $this->enter($uid);
        $this->needRepair($uid, $shopId);
        $price = $this->money($in['price'] ?? null, 'Price');
        $note = $this->text($in, 'note', 2000);
        if ($note === '') {
            throw new \RuntimeException('Write what was found and that the customer agreed.');
        }

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($shopId, $uid, $price, $note) {
            DB::table('service_jobs')->where('id', $job->id)->update(['price' => $price, 'updated_at' => $this->now()]);
            $this->event($shopId, $job->id, $uid, 'price', null, 'Was ৳'.number_format((float) $job->price, 2)."\n".$note, $price);

            return ['job_id' => $job->id, 'price' => $price];
        });
    }

    /* ------------------------------------------------------------ parts */

    /** Parts in stock that can be fitted. Prices are never sent. */
    public function searchParts(?string $uid, string $search): array
    {
        [$shopId] = $this->enter($uid);
        $this->needRepair($uid, $shopId);
        // Every word has to be somewhere, in any order: "a12 display" finds "Display Samsung A12".
        $words = array_slice(preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY), 0, 6);

        $query = DB::table('products as p')
            ->leftJoin('stock_items as u', fn ($j) => $j->on('u.product_id', '=', 'p.id')->where('u.status', 'in_stock')->where('u.shop_id', $shopId))
            ->leftJoin('product_variants as v', 'v.id', '=', 'u.variant_id')
            ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.shop_id', $shopId);
        foreach ($words as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(function ($w) use ($like) {
                foreach (['p.name', 'p.item_code', 'p.product_code', 'p.barcode', 'u.barcode', 'u.serial_number',
                    'b.name', 'c.name', 'v.color', 'v.ram', 'v.storage', 'v.version', 'v.capacity'] as $col) {
                    $w->orWhere($col, 'like', $like);
                }
            });
        }
        $query->groupBy('p.id', 'u.variant_id', 'p.name', 'p.track_type', 'c.name', 'v.color', 'v.ram', 'v.storage', 'v.version', 'v.capacity')
            ->selectRaw('p.id as product_id, u.variant_id, p.name, p.track_type, c.name as category, v.color, v.ram, v.storage, v.version, v.capacity, count(u.id) as available');
        // With nothing typed the list is what can be used now; a search also says what has run out.
        if (! $words) {
            $query->having('available', '>', 0)->where(fn ($w) => $w->whereNull('p.track_type')->orWhere('p.track_type', '!=', 'imei'));
        }

        return $query->orderByRaw('count(u.id) = 0')->orderBy('p.name')->limit(60)->get()
            ->map(fn ($r) => [
                'product_id' => $r->product_id, 'variant_id' => $r->variant_id,
                'name' => $this->partName($r->name, $r),
                'category' => $r->category,
                'available' => (int) $r->available,
                // Handsets are sold one by one with their IMEI; they are not repair parts.
                'imei' => $r->track_type === 'imei',
            ])->all();
    }

    /* ------------------------------------------------------------ extra services (never in stock) */

    public function addExtra(?string $uid, array $in): array
    {
        [$shopId, $desk] = $this->enter($uid);
        $this->needRepair($uid, $shopId);
        $name = $this->text($in, 'name', 150);
        if ($name === '') {
            throw new \RuntimeException('Write what the service is.');
        }
        $cost = $this->money($in['cost'] ?? 0, 'Cost');
        $charge = $this->money($in['charge'] ?? 0, 'Charge');
        if ($cost <= 0 && $charge <= 0) {
            throw new \RuntimeException('Enter the cost or the charge.');
        }
        $account = null;
        if (! empty($in['account_id'])) {
            $this->needDesk($desk);
            if ($cost <= 0) {
                throw new \RuntimeException('There is no cost to pay from the account.');
            }
            $account = $this->account($shopId, $in['account_id']);
        }
        $key = $this->text($in, 'client_key', 60) ?: null;
        // Only when the customer has agreed to pay this on top of the price already given.
        $onTop = ! empty($in['add_to_price']) && $charge > 0;

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($uid, $shopId, $name, $cost, $charge, $account, $key, $onTop) {
            if ($key && DB::table('service_job_extras')->where('job_id', $job->id)->where('client_key', $key)->exists()) {
                return ['job_id' => $job->id, 'duplicate' => true];
            }
            $now = $this->now();
            if ($account) {
                $this->enoughIn($account, $cost);
                Transaction::create([
                    'shop_id' => $shopId, 'account_id' => $account, 'type' => 'debit', 'amount' => $cost,
                    'description' => "Service cost: {$name} ({$job->job_no})", 'reference_type' => 'service_cost',
                    'reference_id' => $job->id, 'date' => BdDate::today(), 'created_by' => $uid,
                ]);
            }
            DB::table('service_job_extras')->insert([
                'id' => (string) Str::uuid(), 'shop_id' => $shopId, 'job_id' => $job->id, 'name' => $name,
                'cost' => $cost, 'charge' => $charge, 'account_id' => $account, 'client_key' => $key,
                'added_by' => $uid, 'created_at' => $now,
            ]);
            $price = round((float) $job->price + ($onTop ? $charge : 0), 2);
            DB::table('service_jobs')->where('id', $job->id)->update(['price' => $price, 'updated_at' => $now]);
            if ($onTop) {
                $this->event($shopId, $job->id, $uid, 'price', null, 'Was ৳'.number_format((float) $job->price, 2)."\nAdded for {$name}", $price);
            }
            // The history is open to everyone on the job, so it carries the name only.
            $this->event($shopId, $job->id, $uid, 'extra_added', null, $name);

            return ['job_id' => $job->id];
        });
    }

    /** For an entry made by mistake: money taken out of an account for it goes back. */
    public function removeExtra(?string $uid, array $in): array
    {
        [$shopId, $desk] = $this->enter($uid);
        $this->needRepair($uid, $shopId);

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($uid, $shopId, $desk, $in) {
            $extra = DB::table('service_job_extras')->where('job_id', $job->id)->where('id', (string) ($in['extra_id'] ?? ''))
                ->whereNull('removed_at')->lockForUpdate()->first();
            if (! $extra) {
                throw new \RuntimeException('This was already removed.');
            }
            if ($extra->account_id) {
                $this->needDesk($desk);
                Transaction::create([
                    'shop_id' => $shopId, 'account_id' => $extra->account_id, 'type' => 'credit', 'amount' => (float) $extra->cost,
                    'description' => "Service cost removed: {$extra->name} ({$job->job_no})", 'reference_type' => 'service_cost_return',
                    'reference_id' => $job->id, 'date' => BdDate::today(), 'created_by' => $uid,
                ]);
            }
            DB::table('service_job_extras')->where('id', $extra->id)->update(['removed_at' => $this->now(), 'removed_by' => $uid]);
            $this->event($shopId, $job->id, $uid, 'extra_removed', null, $extra->name);

            return ['job_id' => $job->id];
        });
    }

    /** Services used before, with the last cost and charge, to pick instead of typing. */
    public function extraNames(?string $uid): array
    {
        [$shopId, $desk, $manage] = $this->enter($uid);
        $this->needRepair($uid, $shopId);

        return DB::table('service_job_extras')->where('shop_id', $shopId)->whereNull('removed_at')
            ->orderByDesc('created_at')->limit(300)->get(['name', 'cost', 'charge'])
            ->unique(fn ($r) => mb_strtolower($r->name))->take(30)
            ->map(fn ($r) => ['name' => $r->name] + ($desk || $manage ? ['cost' => (float) $r->cost, 'charge' => (float) $r->charge] : []))
            ->values()->all();
    }

    /** Parts from stock plus outside services, per job. */
    private function extraCosts(array $jobIds): array
    {
        return DB::table('service_job_extras')->whereIn('job_id', $jobIds)->whereNull('removed_at')
            ->groupBy('job_id')->selectRaw('job_id, sum(cost) as cost')->pluck('cost', 'job_id')->all();
    }

    /* ------------------------------------------------------------ existing customers */

    /** The same customer list the counter sells to, so a repair joins that person's record. */
    public function searchCustomers(?string $uid, string $search): array
    {
        [$shopId, $desk] = $this->enter($uid);
        $this->needDesk($desk);
        $query = DB::table('customers')->where('shop_id', $shopId)->whereNull('archived_at')
            ->where(fn ($w) => $w->whereNull('customer_type')->orWhereNotIn('customer_type', ['walkin', 'walk_in']));
        foreach (array_slice(preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('address', 'like', $like));
        }

        return $query->orderByDesc('updated_at')->orderBy('name')->limit(30)->get(['id', 'name', 'phone', 'address'])
            ->map(fn ($c) => (array) $c)->all();
    }

    private function partName(string $name, ?object $variant): string
    {
        $details = implode(' ', array_filter([
            $variant->color ?? null, $variant->ram ?? null, $variant->storage ?? null, $variant->version ?? null, $variant->capacity ?? null,
        ]));

        return $details === '' ? $name : "{$name} — {$details}";
    }

    /** The units leave sellable stock at once, held for this job. */
    public function addPart(?string $uid, array $in): array
    {
        [$shopId] = $this->enter($uid);
        $this->needRepair($uid, $shopId);
        $productId = (string) ($in['product_id'] ?? '');
        $variantId = ($in['variant_id'] ?? null) ?: null;
        $qty = (int) ($in['quantity'] ?? 1);
        if ($qty < 1 || $qty > 100) {
            throw new \RuntimeException('Quantity must be between 1 and 100.');
        }

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($shopId, $uid, $productId, $variantId, $qty) {
            $product = DB::table('products')->where('shop_id', $shopId)->where('id', $productId)->first();
            if (! $product || $product->track_type === 'imei') {
                throw new \RuntimeException('Part not found.');
            }
            $units = StockItem::withoutShopScope()->where('shop_id', $shopId)->where('product_id', $productId)->where('status', 'in_stock')
                ->when($variantId, fn ($b) => $b->where('variant_id', $variantId), fn ($b) => $b->whereNull('variant_id'))
                ->orderByRaw('(select b.expiry_date from inventory_batches b where b.id = stock_items.batch_id) is null')
                ->orderByRaw('(select b.expiry_date from inventory_batches b where b.id = stock_items.batch_id)')
                ->orderBy('created_at')->orderBy('id')->limit($qty)->lockForUpdate()->get();
            if ($units->count() < $qty) {
                throw new \RuntimeException("Only {$units->count()} in stock.");
            }
            $name = $this->partName($product->name, $variantId ? DB::table('product_variants')->where('id', $variantId)->first() : null);
            $now = $this->now();
            foreach ($units as $unit) {
                $partId = (string) Str::uuid();
                StockItem::withoutShopScope()->whereKey($unit->id)->update(['status' => 'reserved']);
                DB::table('service_job_parts')->insert([
                    'id' => $partId, 'shop_id' => $shopId, 'job_id' => $job->id, 'product_id' => $productId,
                    'variant_id' => $unit->variant_id, 'stock_item_id' => $unit->id, 'name' => mb_substr($name, 0, 255),
                    'unit_cost' => (float) ($unit->cost_price ?: $product->cost_price ?: 0), 'added_by' => $uid, 'created_at' => $now,
                ]);
                $this->movement($uid, $shopId, $productId, $unit->variant_id, $unit->id, 'out', 'service', $job->id, "Used in {$job->job_no}");
            }
            DB::table('service_jobs')->where('id', $job->id)->update(['updated_at' => $now]);
            $this->event($shopId, $job->id, $uid, 'part_added', null, "{$name} × {$qty}");

            return ['job_id' => $job->id, 'added' => $qty];
        });
    }

    public function removePart(?string $uid, array $in): array
    {
        [$shopId] = $this->enter($uid);
        $this->needRepair($uid, $shopId);

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($shopId, $uid, $in) {
            $part = DB::table('service_job_parts')->where('job_id', $job->id)->where('id', (string) ($in['part_id'] ?? ''))
                ->whereNull('removed_at')->lockForUpdate()->first();
            if (! $part) {
                throw new \RuntimeException('This part was already removed.');
            }
            $this->releasePart($uid, $shopId, $job, $part);
            $this->event($shopId, $job->id, $uid, 'part_removed', null, $part->name);

            return ['job_id' => $job->id];
        });
    }

    private function releasePart(string $uid, string $shopId, object $job, object $part): void
    {
        $back = StockItem::withoutShopScope()->where('shop_id', $shopId)->whereKey($part->stock_item_id)
            ->where('status', 'reserved')->update(['status' => 'in_stock']);
        if ($back) {
            $this->movement($uid, $shopId, $part->product_id, $part->variant_id, $part->stock_item_id, 'in', 'service_return', $job->id, "Returned from {$job->job_no}");
        }
        DB::table('service_job_parts')->where('id', $part->id)->update(['removed_at' => $this->now(), 'removed_by' => $uid]);
    }

    private function movement(string $uid, string $shopId, string $productId, ?string $variantId, string $stockId, string $type, string $ref, string $refId, string $text): void
    {
        InventoryMovement::create([
            'shop_id' => $shopId, 'product_id' => $productId, 'variant_id' => $variantId, 'stock_item_id' => $stockId,
            'type' => $type, 'quantity' => 1, 'reference_type' => $ref, 'reference_id' => $refId,
            'description' => $text, 'created_by' => $uid,
        ]);
    }

    /* ------------------------------------------------------------ money */

    public function addAdvance(?string $uid, array $in): array
    {
        [$shopId, $desk] = $this->enter($uid);
        $this->needDesk($desk);
        $amount = $this->money($in['amount'] ?? 0, 'Amount');
        if ($amount <= 0) {
            throw new \RuntimeException('Enter the amount.');
        }
        $account = $this->account($shopId, $in['account_id'] ?? null);
        $key = $this->text($in, 'client_key', 60) ?: null;

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($shopId, $uid, $amount, $account, $key) {
            if ($key && DB::table('service_job_events')->where('job_id', $job->id)->where('client_key', $key)->exists()) {
                return ['job_id' => $job->id, 'duplicate' => true];
            }
            $this->takeAdvance($shopId, $job->id, $job->job_no, $uid, $account, $amount, $key);

            return ['job_id' => $job->id];
        });
    }

    public function refundAdvance(?string $uid, array $in): array
    {
        [$shopId, $desk] = $this->enter($uid);
        $this->needDesk($desk);
        $amount = $this->money($in['amount'] ?? 0, 'Amount');
        if ($amount <= 0) {
            throw new \RuntimeException('Enter the amount.');
        }
        $account = $this->account($shopId, $in['account_id'] ?? null);
        $key = $this->text($in, 'client_key', 60) ?: null;

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($shopId, $uid, $amount, $account, $key) {
            if ($key && DB::table('service_job_events')->where('job_id', $job->id)->where('client_key', $key)->exists()) {
                return ['job_id' => $job->id, 'duplicate' => true];
            }
            $this->giveBack($shopId, $job, $uid, $account, $amount, $key);

            return ['job_id' => $job->id];
        });
    }

    private function takeAdvance(string $shopId, string $jobId, string $jobNo, string $uid, string $account, float $amount, ?string $key = null): void
    {
        Transaction::create([
            'shop_id' => $shopId, 'account_id' => $account, 'type' => 'credit', 'amount' => $amount,
            'description' => "Service advance: {$jobNo}", 'reference_type' => 'service_advance', 'reference_id' => $jobId,
            'date' => BdDate::today(), 'created_by' => $uid,
        ]);
        $this->event($shopId, $jobId, $uid, 'advance', null, null, $amount, $key);
    }

    private function giveBack(string $shopId, object $job, string $uid, string $account, float $amount, ?string $key = null): void
    {
        $held = $this->advances([$job->id])[$job->id] ?? 0.0;
        if ($amount > $held + 0.001) {
            throw new \RuntimeException('Only ৳'.number_format($held, 2).' of advance is held for this job.');
        }
        $this->enoughIn($account, $amount);
        Transaction::create([
            'shop_id' => $shopId, 'account_id' => $account, 'type' => 'debit', 'amount' => $amount,
            'description' => "Service advance returned: {$job->job_no}", 'reference_type' => 'service_advance_refund',
            'reference_id' => $job->id, 'date' => BdDate::today(), 'created_by' => $uid,
        ]);
        $this->event($shopId, $job->id, $uid, 'refund', null, null, $amount, $key);
    }

    private function enoughIn(string $account, float $amount): void
    {
        $balance = (float) DB::table('accounts')->where('id', $account)->lockForUpdate()->value('current_balance');
        if ($balance + 0.001 < $amount) {
            throw new \RuntimeException('Not enough balance in this account. Available: ৳'.number_format($balance, 2));
        }
    }

    /**
     * Hand the device over. A repaired job becomes "delivered", one that could
     * not be repaired becomes "returned". An invoice is made when there is a
     * charge, or when parts were used (so their cost reaches the profit report).
     */
    public function deliver(?string $uid, array $in): array
    {
        [$shopId, $desk] = $this->enter($uid);
        $this->needDesk($desk);
        $price = $this->money($in['final_price'] ?? null, 'Final price');
        $paidNow = $this->money($in['paid_now'] ?? 0, 'Paid now');
        $note = $this->text($in, 'note', 2000);

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($uid, $shopId, $in, $price, $paidNow, $note) {
            if (! in_array($job->status, ['ready', 'not_repaired'], true)) {
                throw new \RuntimeException('Mark the job Ready (or Not repaired) before handing it over.');
            }
            $repaired = $job->status === 'ready';
            $parts = DB::table('service_job_parts')->where('job_id', $job->id)->whereNull('removed_at')->lockForUpdate()->get();
            $cost = round((float) $parts->sum('unit_cost') + (float) ($this->extraCosts([$job->id])[$job->id] ?? 0), 2);

            $mine = Transaction::withoutShopScope()->where('shop_id', $shopId)->where('reference_id', $job->id)
                ->whereIn('reference_type', ['service_advance', 'service_advance_refund'])->where('status', 'active')
                ->lockForUpdate()->get();
            $received = round((float) $mine->where('type', 'credit')->sum('amount'), 2);
            $returned = round((float) $mine->where('type', 'debit')->sum('amount'), 2);
            $held = round($received - $returned, 2);

            $rest = round(max(0, $price - $held), 2);
            if ($paidNow > $rest + 0.001) {
                throw new \RuntimeException('Only ৳'.number_format($rest, 2).' is left to pay.');
            }
            $excess = round(max(0, $held - $price), 2);
            $makeSale = $price > 0 || $parts->isNotEmpty() || $cost > 0;
            $account = ($paidNow > 0 || $excess > 0) ? $this->account($shopId, $in['account_id'] ?? null) : null;

            $saleId = null;
            if ($makeSale) {
                if ($excess > 0) {
                    $this->enoughIn($account, $excess);
                }
                $result = $this->sales->run($uid, [
                    'invoice_no' => 'POS-TEMP-'.substr((string) hrtime(true), -8),
                    'customer_id' => $job->customer_id,
                    'sale_type' => $price - $held - $paidNow > 0.001 ? 'due' : 'cash',
                    'paid_amount' => $paidNow,
                    'customer_paid' => $paidNow,
                    'notes' => "Servicing {$job->job_no}",
                    'items' => [[
                        'quantity' => 1,
                        'unit_price' => $price,
                        'is_extra_line' => true,
                        'extra_line_label' => "Mobile Servicing {$job->job_no} ({$job->device})",
                        // The customer sees one line; the parts cost stays inside it.
                        'extra_line_kind' => $cost > 0 ? 'product' : 'service',
                        'extra_line_cost' => $cost,
                    ]],
                    'payments' => $paidNow > 0 ? [['account_id' => $account, 'amount' => $paidNow]] : [],
                ]);
                $saleId = $result['sale_id'];
                $sale = Sale::withoutShopScope()->findOrFail($saleId);
                // Reported as a service (which it is), with the parts cost kept.
                DB::table('sale_items')->where('sale_id', $saleId)->update(['extra_line_kind' => 'service']);

                // Count the advance, taken earlier, as part of this invoice.
                if ($received > 0) {
                    $paid = round(min($price, $held + $paidNow), 2);
                    $sale->update([
                        'paid_amount' => $paid,
                        'due_amount' => round($price - $paid, 2),
                        'customer_paid' => round($received + $paidNow, 2),
                        'change_amount' => round($received + $paidNow - $paid, 2),
                    ]);
                    foreach ($mine as $tx) {
                        $tx->update([
                            'reference_type' => $tx->type === 'credit' ? 'sale' : 'sale_change',
                            'reference_id' => $saleId,
                        ]);
                    }
                    $due = Due::withoutShopScope()->where('sale_id', $saleId)->where('shop_id', $shopId)->first();
                    if ($due) {
                        if ($price - $paid <= 0.001) {
                            $due->delete();
                        } else {
                            $due->update(['paid_amount' => $paid, 'remaining_amount' => round($price - $paid, 2), 'status' => 'pending']);
                        }
                    }
                    if ($excess > 0) {
                        Transaction::create([
                            'shop_id' => $shopId, 'account_id' => $account, 'type' => 'debit', 'amount' => $excess,
                            'description' => "Service advance returned: {$job->job_no}", 'reference_type' => 'sale_change',
                            'reference_id' => $saleId, 'date' => BdDate::today(), 'created_by' => $uid,
                        ]);
                    }
                }

                // The held units are now used up.
                foreach ($parts as $part) {
                    StockItem::withoutShopScope()->where('shop_id', $shopId)->whereKey($part->stock_item_id)
                        ->where('status', 'reserved')->update(['status' => 'sold', 'sale_id' => $saleId]);
                }
            } elseif ($held > 0) {
                $this->giveBack($shopId, $job, $uid, $account, $held);
            }

            $status = $repaired ? 'delivered' : 'returned';
            $now = $this->now();
            DB::table('service_jobs')->where('id', $job->id)->update([
                'status' => $status, 'status_note' => $note ?: $job->status_note, 'final_price' => $price,
                'advance_total' => min($held, $price), 'sale_id' => $saleId,
                'closed_at' => $now, 'closed_by' => $uid, 'updated_at' => $now,
                'commission' => $repaired ? $this->commission($shopId, $job->technician_id, $price - $cost) : null,
                'lock_code' => null, 'lock_pattern' => null,
            ]);
            if (abs($price - (float) $job->price) > 0.001) {
                $this->event($shopId, $job->id, $uid, 'price', null, 'Changed at delivery. Was ৳'.number_format((float) $job->price, 2), $price);
            }
            $this->event($shopId, $job->id, $uid, $status, $status, $note ?: null, $price);

            return ['job_id' => $job->id, 'status' => $status, 'sale_id' => $saleId, 'returned_to_customer' => $excess];
        });
    }

    /** A job entered by mistake, or taken back before any work. */
    public function cancel(?string $uid, array $in): array
    {
        [$shopId, , $manage] = $this->enter($uid);
        if (! $manage) {
            throw new AuthorizationException('Only a shop admin or manager can cancel a job.');
        }
        $note = $this->text($in, 'note', 2000);
        if ($note === '') {
            throw new \RuntimeException('Write why the job is cancelled.');
        }

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($uid, $shopId, $in, $note) {
            // A cancelled job makes no invoice, so money already spent on it would vanish from the profit.
            if (($this->extraCosts([$job->id])[$job->id] ?? 0) > 0) {
                throw new \RuntimeException('This job has extra service costs. Remove them if nothing was spent; otherwise mark it Not repaired and hand it over, so the cost is counted.');
            }
            foreach (DB::table('service_job_parts')->where('job_id', $job->id)->whereNull('removed_at')->lockForUpdate()->get() as $part) {
                $this->releasePart($uid, $shopId, $job, $part);
            }
            $held = $this->advances([$job->id])[$job->id] ?? 0.0;
            if ($held > 0) {
                $this->giveBack($shopId, $job, $uid, $this->account($shopId, $in['account_id'] ?? null), $held);
            }
            $now = $this->now();
            DB::table('service_jobs')->where('id', $job->id)->update([
                'status' => 'cancelled', 'status_note' => $note, 'closed_at' => $now, 'closed_by' => $uid, 'updated_at' => $now,
                'lock_code' => null, 'lock_pattern' => null,
            ]);
            $this->event($shopId, $job->id, $uid, 'cancelled', 'cancelled', $note);

            return ['job_id' => $job->id, 'status' => 'cancelled'];
        });
    }

    /* ------------------------------------------------------------ photos */

    public const MAX_PHOTOS = 4;

    /** A picture of the device as it came in, already made small by the screen. */
    public function addPhoto(?string $uid, array $in): array
    {
        [$shopId] = $this->enter($uid);
        $this->needRepair($uid, $shopId);
        $data = base64_decode((string) preg_replace('/^data:image\/jpe?g;base64,/', '', (string) ($in['data'] ?? '')), true);
        $info = $data ? @getimagesizefromstring($data) : false;
        if (! $info || $info[2] !== IMAGETYPE_JPEG || $info[0] > 2000 || $info[1] > 2000) {
            throw new \RuntimeException('This picture could not be read. Take it again.');
        }
        if (strlen($data) > 900 * 1024) {
            throw new \RuntimeException('This picture is too big.');
        }

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($uid, $shopId, $data) {
            if (DB::table('service_job_photos')->where('job_id', $job->id)->whereNull('deleted_at')->count() >= self::MAX_PHOTOS) {
                throw new \RuntimeException('A job can have '.self::MAX_PHOTOS.' photos.');
            }
            $id = (string) Str::uuid();
            // Private storage: the web server cannot serve these directly.
            $path = "service-photos/{$shopId}/{$job->id}/{$id}.jpg";
            if (! Storage::disk('local')->put($path, $data)) {
                throw new \RuntimeException('The picture could not be saved.');
            }
            DB::table('service_job_photos')->insert(['id' => $id, 'shop_id' => $shopId, 'job_id' => $job->id, 'path' => $path,
                'size' => strlen($data), 'added_by' => $uid, 'created_at' => $this->now()]);

            return ['job_id' => $job->id, 'photo_id' => $id];
        });
    }

    public function photos(?string $uid, string $jobId): array
    {
        [$shopId] = $this->enter($uid);
        $this->needRepair($uid, $shopId);
        $this->find($shopId, $jobId);

        return DB::table('service_job_photos')->where('job_id', $jobId)->whereNull('deleted_at')->orderBy('created_at')->orderBy('id')->get()
            ->map(function ($p) {
                $data = Storage::disk('local')->get($p->path);

                return $data === null ? null : ['id' => $p->id, 'src' => 'data:image/jpeg;base64,'.base64_encode($data)];
            })->filter()->values()->all();
    }

    public function removePhoto(?string $uid, array $in): array
    {
        [$shopId, $desk] = $this->enter($uid);
        $this->needDesk($desk);

        return $this->onOpenJob($shopId, (string) ($in['job_id'] ?? ''), function ($job) use ($shopId, $in) {
            $photo = DB::table('service_job_photos')->where('shop_id', $shopId)->where('job_id', $job->id)
                ->where('id', (string) ($in['photo_id'] ?? ''))->whereNull('deleted_at')->first()
                ?? throw new \RuntimeException('This photo was already removed.');
            Storage::disk('local')->delete($photo->path);
            DB::table('service_job_photos')->where('id', $photo->id)->update(['deleted_at' => $this->now()]);

            return ['job_id' => $job->id];
        });
    }

    /* ------------------------------------------------------------ commission */

    /** Only the owner or manager sees or sets what technicians earn per job. */
    public function commissions(?string $uid): array
    {
        [$shopId, , $manage] = $this->enter($uid);
        if (! $manage) {
            throw new AuthorizationException('Only a shop admin or manager can see commission.');
        }

        return DB::table('service_commissions')->where('shop_id', $shopId)->get()
            ->map(fn ($c) => ['user_id' => $c->user_id, 'type' => $c->type, 'value' => (float) $c->value])->all();
    }

    public function setCommission(?string $uid, array $in): array
    {
        [$shopId, , $manage] = $this->enter($uid);
        if (! $manage) {
            throw new AuthorizationException('Only a shop admin or manager can set commission.');
        }
        $user = $this->technician($shopId, $in['user_id'] ?? null) ?? throw new \RuntimeException('Choose the technician.');
        $type = (string) ($in['type'] ?? 'none');
        $key = ['shop_id' => $shopId, 'user_id' => $user];
        if ($type === 'none') {
            DB::table('service_commissions')->where($key)->delete();

            return ['ok' => true];
        }
        if (! in_array($type, ['percent', 'fixed'], true)) {
            throw new \RuntimeException('Choose the kind of commission.');
        }
        $value = $this->money($in['value'] ?? null, 'Commission');
        if ($value <= 0 || ($type === 'percent' && $value > 100)) {
            throw new \RuntimeException($type === 'percent' ? 'Enter a percentage from 1 to 100.' : 'Enter the amount per job.');
        }
        DB::table('service_commissions')->updateOrInsert($key, ['type' => $type, 'value' => $value, 'updated_at' => $this->now()]);

        return ['ok' => true];
    }

    /** Worked out once, at delivery, so a later change of rate does not rewrite the past. */
    private function commission(string $shopId, ?string $technician, float $earned): ?float
    {
        $rule = $technician ? DB::table('service_commissions')->where('shop_id', $shopId)->where('user_id', $technician)->first() : null;
        if (! $rule) {
            return null;
        }

        return round($rule->type === 'percent' ? max(0, $earned) * (float) $rule->value / 100 : (float) $rule->value, 2);
    }

    /* ------------------------------------------------------------ screen lock */

    /** Encrypted columns for whichever of the two was sent. */
    private function lock(array $in): array
    {
        $out = [];
        if (array_key_exists('lock_code', $in)) {
            $code = $this->text($in, 'lock_code', 40);
            $out['lock_code'] = $code === '' ? null : Crypt::encryptString($code);
        }
        if (array_key_exists('lock_pattern', $in)) {
            $pattern = (string) ($in['lock_pattern'] ?? '');
            if ($pattern !== '' && (! preg_match('/^[1-9]{2,9}$/', $pattern) || count(array_unique(str_split($pattern))) !== strlen($pattern))) {
                throw new \RuntimeException('Draw the pattern again.');
            }
            $out['lock_pattern'] = $pattern === '' ? null : Crypt::encryptString($pattern);
        }

        return $out;
    }

    private function unlock(?string $value): ?string
    {
        return $value ? rescue(fn () => Crypt::decryptString($value), null) : null;
    }

    /* ------------------------------------------------------------ report */

    /** Jobs closed between two dates, with income, parts cost and profit. */
    public function report(?string $uid, ?string $from, ?string $to): array
    {
        [$shopId, , $manage] = $this->enter($uid);
        if (! $manage) {
            throw new AuthorizationException('Only a shop admin or manager can see the report.');
        }
        $from = $from ? substr($from, 0, 10) : null;
        $to = $to ? substr($to, 0, 10) : null;

        $jobs = $this->jobs($shopId)->whereIn('j.status', self::CLOSED)
            ->when($from, fn ($b) => $b->where('j.closed_at', '>=', $from.' 00:00:00'))
            ->when($to, fn ($b) => $b->where('j.closed_at', '<=', $to.' 23:59:59'))
            ->orderByDesc('j.closed_at')->get([...$this->columns(), 's.total_amount as sale_total']);

        $costs = DB::table('service_job_parts')->whereIn('job_id', $jobs->pluck('id'))->whereNull('removed_at')
            ->groupBy('job_id')->selectRaw('job_id, sum(unit_cost) as cost')->pluck('cost', 'job_id');
        $outside = $this->extraCosts($jobs->pluck('id')->all());
        $refunds = DB::table('returns')->whereIn('sale_id', $jobs->pluck('sale_id')->filter())
            ->where(fn ($w) => $w->whereNull('is_deleted')->orWhere('is_deleted', false))
            ->whereNotIn('status', ['voided', 'cancelled'])
            ->groupBy('sale_id')->selectRaw('sale_id, sum(total_return_value) as value')->pluck('value', 'sale_id');

        $rows = $jobs->map(function ($j) use ($costs, $outside, $refunds) {
            $income = $j->sale_id && $j->sale_status !== 'cancelled'
                ? max(0, (float) $j->sale_total - (float) ($refunds[$j->sale_id] ?? 0)) : 0.0;
            $cost = (float) ($costs[$j->id] ?? 0);
            $extra = (float) ($outside[$j->id] ?? 0);

            // A cancelled invoice earns nothing, so no commission either.
            $commission = $j->sale_status === 'cancelled' ? 0.0 : (float) $j->commission;

            return $this->present($j, []) + ['income' => round($income, 2), 'parts_cost' => round($cost, 2), 'extra_cost' => round($extra, 2),
                'profit' => round($income - $cost - $extra, 2), 'commission' => round($commission, 2)];
        });

        $total = fn ($set) => [
            'jobs' => $set->count(),
            'delivered' => $set->where('status', 'delivered')->count(),
            'returned' => $set->where('status', 'returned')->count(),
            'cancelled' => $set->where('status', 'cancelled')->count(),
            'income' => round($set->sum('income'), 2),
            'parts_cost' => round($set->sum('parts_cost'), 2),
            'extra_cost' => round($set->sum('extra_cost'), 2),
            'profit' => round($set->sum('profit'), 2),
            'commission' => round($set->sum('commission'), 2),
            'due' => round($set->sum('due'), 2),
        ];

        return [
            'rows' => $rows->values()->all(),
            'totals' => $total($rows),
            'technicians' => $rows->groupBy(fn ($r) => $r['technician_name'] ?: 'Unassigned')
                ->map(fn ($set, $name) => ['name' => $name] + $total($set))->values()->all(),
        ];
    }

    /* ------------------------------------------------------------ helpers */

    private function find(string $shopId, string $jobId): object
    {
        return DB::table('service_jobs')->where('shop_id', $shopId)->where('id', $jobId)->first()
            ?? throw new \RuntimeException('Job not found.');
    }

    /** Runs the change with the job locked, so two devices cannot overlap. */
    private function onOpenJob(string $shopId, string $jobId, \Closure $work): array
    {
        return DB::transaction(function () use ($shopId, $jobId, $work) {
            $job = DB::table('service_jobs')->where('shop_id', $shopId)->where('id', $jobId)->lockForUpdate()->first();
            if (! $job) {
                throw new \RuntimeException('Job not found.');
            }
            if (in_array($job->status, self::CLOSED, true)) {
                throw new \RuntimeException("This job is already {$job->status}.");
            }

            return $work($job);
        });
    }

    private function event(string $shopId, string $jobId, ?string $uid, string $type, ?string $status = null, ?string $note = null, ?float $amount = null, ?string $key = null): void
    {
        DB::table('service_job_events')->insert([
            'id' => (string) Str::uuid(), 'shop_id' => $shopId, 'job_id' => $jobId, 'type' => $type, 'status' => $status,
            'note' => $note, 'amount' => $amount, 'client_key' => $key, 'user_id' => $uid, 'created_at' => $this->now(),
            'seq' => (int) DB::table('service_job_events')->where('job_id', $jobId)->max('seq') + 1,
        ]);
    }

    /**
     * The customer picked from the list, as long as the number still fits them.
     * A record without a proper mobile number gets this one.
     */
    private function chosenCustomer(string $shopId, mixed $id, string $phone, string $address): ?string
    {
        $found = $id ? Customer::withoutShopScope()->where('shop_id', $shopId)->whereKey((string) $id)
            ->whereNotIn('customer_type', ['walkin', 'walk_in'])->whereNull('archived_at')->first() : null;
        if (! $found) {
            return null;
        }
        $known = substr((string) preg_replace('/\D/', '', (string) $found->phone), -10);
        if (strlen($known) === 10 && $known !== substr($phone, -10)) {
            return null;
        }
        $fill = [];
        if (strlen($known) < 10) {
            $fill['phone'] = $phone;
        }
        if ($address !== '' && ! $found->address) {
            $fill['address'] = $address;
        }
        if ($fill) {
            $found->update($fill);
        }

        return $found->id;
    }

    /** The shop's customer with this phone number, added if there is none. */
    private function customer(string $shopId, string $name, string $phone, string $address): string
    {
        $found = Customer::withoutShopScope()->where('shop_id', $shopId)
            ->whereRaw("right(replace(replace(replace(coalesce(phone,''), '-', ''), ' ', ''), '+', ''), 10) = ?", [substr($phone, -10)])
            ->whereNotIn('customer_type', ['walkin', 'walk_in'])
            ->whereNull('archived_at')->orderBy('created_at')->first();
        if ($found) {
            if ($address !== '' && ! $found->address) {
                $found->update(['address' => $address]);
            }

            return $found->id;
        }

        return Customer::create([
            'shop_id' => $shopId, 'name' => $name, 'phone' => $phone, 'address' => $address ?: null,
        ])->id;
    }

    private function phone(string $raw): string
    {
        $digits = preg_replace('/\D/', '', strtr($raw, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
        if (str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        }
        if (! preg_match('/^01\d{9}$/', $digits)) {
            throw new \RuntimeException('Enter the customer\'s 11-digit mobile number (01XXXXXXXXX).');
        }

        return $digits;
    }

    private function technician(string $shopId, mixed $id): ?string
    {
        if (! $id) {
            return null;
        }
        if (! DB::table('user_shop_roles')->where('shop_id', $shopId)->where('user_id', $id)->where('status', 'active')->exists()) {
            throw new \RuntimeException('That person is not on this shop\'s staff.');
        }

        return (string) $id;
    }

    private function account(string $shopId, mixed $id): string
    {
        $ok = $id && DB::table('accounts')->where('shop_id', $shopId)->where('id', $id)
            ->where(fn ($w) => $w->whereNull('status')->orWhere('status', 'active'))->exists();
        if (! $ok) {
            throw new \RuntimeException('Choose the account for this money.');
        }

        return (string) $id;
    }

    private function text(array $in, string $key, int $max): string
    {
        return mb_substr(trim((string) ($in[$key] ?? '')), 0, $max);
    }

    private function money(mixed $value, string $label): float
    {
        if ($value === null || $value === '') {
            $value = 0;
        }
        if (! is_numeric($value) || (float) $value < 0 || (float) $value > 10000000) {
            throw new \RuntimeException("{$label} must be a number from 0 upward.");
        }

        return round((float) $value, 2);
    }

    /** Times are kept as Bangladesh wall-clock time. */
    private function dateTime(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }
        try {
            return Carbon::parse(str_replace('T', ' ', (string) $value))->format('Y-m-d H:i:00');
        } catch (\Throwable) {
            throw new \RuntimeException('The delivery date or time is not valid.');
        }
    }

    private function now(): string
    {
        return Carbon::now('Asia/Dhaka')->format('Y-m-d H:i:s');
    }
}
