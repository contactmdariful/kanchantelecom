<?php

namespace App\Services\Inventory;

use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\VariantGroup;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stock moves between shops in two steps, so neither shop's count can change
 * without the other side knowing: the sender's units leave stock at once
 * ("transferred"), and join the receiver's stock only when the receiver
 * confirms. Cancelling puts them back. Goods move at their cost price; no
 * money or account balance changes in either shop.
 *
 * This is the one place that works across two shops, so it reads without the
 * shop scope and names the shop on every query.
 */
class StockTransferService
{
    private const SEND_ROLES = ['shop_admin', 'manager', 'inventory_staff'];

    /** Shops that stock can be sent to (names only). */
    public function shops(?string $uid): array
    {
        if (! $this->allowedAnywhere($uid)) {
            throw new AuthorizationException('permission denied');
        }

        return Shop::query()->where('status', 'active')->orderBy('name')->get(['id', 'name'])
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->all();
    }

    /** In-stock products of the sending shop, one row per product and variant. */
    public function available(?string $uid, string $shopId, ?string $search): array
    {
        $this->authorizeShop($uid, $shopId);
        $search = trim((string) $search);

        $groups = DB::table('stock_items as s')
            ->join('products as p', 'p.id', '=', 's.product_id')
            ->where('s.shop_id', $shopId)->where('p.shop_id', $shopId)->where('s.status', 'in_stock')
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('p.model', 'like', $like)
                    ->orWhere('p.barcode', 'like', $like)->orWhere('p.product_code', 'like', $like)
                    ->orWhere('s.imei1', 'like', $like)->orWhere('s.imei2', 'like', $like)
                    ->orWhere('s.serial_number', 'like', $like)->orWhere('s.barcode', 'like', $like));
            })
            ->groupBy('s.product_id', 's.variant_id', 'p.name', 'p.model', 'p.track_type')
            ->orderBy('p.name')->limit(30)
            ->get(['s.product_id', 's.variant_id', 'p.name', 'p.model', 'p.track_type', DB::raw('COUNT(*) as qty')]);

        $variants = ProductVariant::withoutShopScope()->whereIn('id', $groups->pluck('variant_id')->filter()->all())->get()->keyBy('id');

        return $groups->map(function ($g) use ($shopId, $variants) {
            $tracked = in_array($g->track_type, ['imei', 'serial'], true);

            return [
                'product_id' => $g->product_id,
                'variant_id' => $g->variant_id,
                'name' => $g->name,
                'model' => $g->model,
                'track_type' => $g->track_type,
                'variant_label' => $this->variantLabel($variants->get($g->variant_id)),
                'quantity' => (int) $g->qty,
                'units' => $tracked ? StockItem::withoutShopScope()
                    ->where('shop_id', $shopId)->where('product_id', $g->product_id)->where('status', 'in_stock')
                    ->when($g->variant_id, fn ($q) => $q->where('variant_id', $g->variant_id), fn ($q) => $q->whereNull('variant_id'))
                    ->orderBy('created_at')->orderBy('id')->limit(500)->get()
                    ->map(fn ($u) => ['id' => $u->id, 'identifier' => $this->identifier($u), 'color' => $u->color])->all() : [],
            ];
        })->all();
    }

    public function send(?string $uid, array $payload): array
    {
        $from = (string) ($payload['from_shop'] ?? '');
        $to = (string) ($payload['to_shop'] ?? '');
        $lines = (array) ($payload['items'] ?? []);
        $this->authorizeShop($uid, $from);

        if ($from === $to) {
            throw new \RuntimeException('Choose a different shop to send to.');
        }
        $target = Shop::query()->where('id', $to)->where('status', 'active')->first();
        if (! $target) {
            throw new \RuntimeException('The receiving shop is not available.');
        }
        if (! $lines) {
            throw new \RuntimeException('Add at least one item.');
        }

        return DB::transaction(function () use ($uid, $from, $to, $target, $lines, $payload) {
            // One transfer at a time gets the next number.
            $last = DB::table('stock_transfers')->lockForUpdate()->orderByDesc('transfer_no')->value('transfer_no');
            $number = 'ST-'.str_pad((string) (((int) substr((string) $last, 3)) + 1), 6, '0', STR_PAD_LEFT);
            $id = (string) Str::uuid7();

            $units = $this->pickUnits($from, $lines);
            $products = Product::withoutShopScope()->whereIn('id', $units->pluck('product_id')->unique())->get()->keyBy('id');
            $variants = ProductVariant::withoutShopScope()->whereIn('id', $units->pluck('variant_id')->filter()->unique())->get()->keyBy('id');

            DB::table('stock_transfers')->insert([
                'id' => $id,
                'transfer_no' => $number,
                'from_shop_id' => $from,
                'to_shop_id' => $to,
                'status' => 'sent',
                'total_qty' => $units->count(),
                'total_cost' => $units->sum(fn ($u) => (float) $u->cost_price),
                'note' => trim((string) ($payload['note'] ?? '')) ?: null,
                'sent_by' => $uid,
                'sent_at' => now(),
            ]);

            foreach ($units as $unit) {
                DB::table('stock_transfer_items')->insert([
                    'id' => (string) Str::uuid7(),
                    'transfer_id' => $id,
                    'stock_item_id' => $unit->id,
                    'from_product_id' => $unit->product_id,
                    'product_name' => (string) $products->get($unit->product_id)?->name,
                    'variant_label' => $this->variantLabel($variants->get($unit->variant_id)),
                    'identifier' => $this->identifier($unit),
                    'cost_price' => (float) $unit->cost_price,
                ]);
                $this->move($unit, 'transferred', 'transfer_out', $id, "{$number} to {$target->name}", $uid);
            }

            return ['id' => $id, 'transfer_no' => $number, 'total_qty' => $units->count()];
        });
    }

    public function receive(?string $uid, string $transferId): array
    {
        return DB::transaction(function () use ($uid, $transferId) {
            $transfer = $this->pending($transferId);
            $this->authorizeShop($uid, $transfer->to_shop_id);

            $to = $transfer->to_shop_id;
            $fromName = Shop::query()->where('id', $transfer->from_shop_id)->value('name');
            $items = DB::table('stock_transfer_items')->where('transfer_id', $transferId)->orderBy('id')->get();
            $sources = StockItem::withoutShopScope()->whereIn('id', $items->pluck('stock_item_id'))->get()->keyBy('id');
            $products = [];
            $variants = [];
            $batches = [];

            foreach ($items as $item) {
                $source = $sources->get($item->stock_item_id);
                if (! $source || $source->status !== 'transferred' || $source->shop_id !== $transfer->from_shop_id) {
                    throw new \RuntimeException("\"{$item->product_name}\" is no longer marked as sent. Cancel this transfer and send it again.");
                }

                $product = $products[$item->from_product_id] ??= $this->productIn($to, $item->from_product_id);
                $variantId = null;
                if ($source->variant_id) {
                    $variantId = $variants[$source->variant_id] ??= $this->variantIn($to, $product, $source->variant_id);
                }
                $batchId = null;
                if ($source->batch_id) {
                    $batchId = $batches[$source->batch_id] ??= $this->batchIn($uid, $to, $product, $source->batch_id);
                    InventoryBatch::withoutShopScope()->where('id', $batchId)->increment('quantity_received');
                }

                $unit = $this->arrive($to, $product, $source, $variantId, $batchId);
                StockUnitLedger::record($unit, 'transfer_in', 'stock_transfer', $transferId, 1, 0, "{$transfer->transfer_no} from {$fromName}");
                $this->movement($unit, 'transfer_in', $transferId, "{$transfer->transfer_no} from {$fromName}", $uid);

                DB::table('stock_transfer_items')->where('id', $item->id)
                    ->update(['to_product_id' => $product->id, 'received_stock_item_id' => $unit->id]);
            }

            DB::table('stock_transfers')->where('id', $transferId)
                ->update(['status' => 'received', 'received_by' => $uid, 'received_at' => now()]);

            return ['id' => $transferId, 'transfer_no' => $transfer->transfer_no, 'total_qty' => $items->count()];
        });
    }

    /** Before it is received, either side can call it off; the stock goes back to the sender. */
    public function cancel(?string $uid, string $transferId, ?string $reason): array
    {
        return DB::transaction(function () use ($uid, $transferId, $reason) {
            $transfer = $this->pending($transferId);
            if (! $this->canAct($uid, $transfer->from_shop_id) && ! $this->canAct($uid, $transfer->to_shop_id)) {
                throw new AuthorizationException('permission denied');
            }

            $ids = DB::table('stock_transfer_items')->where('transfer_id', $transferId)->pluck('stock_item_id');
            $units = StockItem::withoutShopScope()->where('shop_id', $transfer->from_shop_id)
                ->whereIn('id', $ids)->where('status', 'transferred')->lockForUpdate()->get();
            foreach ($units as $unit) {
                $this->move($unit, 'in_stock', 'transfer_in', $transferId, "{$transfer->transfer_no} cancelled", $uid);
            }

            DB::table('stock_transfers')->where('id', $transferId)->update([
                'status' => 'cancelled', 'cancelled_by' => $uid, 'cancelled_at' => now(),
                'cancel_reason' => trim((string) $reason) ?: null,
            ]);

            return ['id' => $transferId, 'transfer_no' => $transfer->transfer_no, 'total_qty' => $units->count()];
        });
    }

    /** Transfers of one shop (in or out), or of every shop for the owner. */
    public function list(?string $uid, ?string $shopId, ?string $status): array
    {
        $shopId = Authz::requestedShop($uid) ?? $shopId;
        if ($shopId) {
            $this->authorizeShop($uid, $shopId);
        } elseif (! Authz::isSuperAdmin($uid)) {
            throw new AuthorizationException('permission denied');
        }

        return $this->transferQuery()
            ->when($shopId, fn ($q) => $q->where(fn ($w) => $w->where('t.from_shop_id', $shopId)->orWhere('t.to_shop_id', $shopId)))
            ->when($status, fn ($q) => $q->where('t.status', $status))
            ->orderByRaw("t.status = 'sent' DESC")->orderByDesc('t.sent_at')->orderByDesc('t.transfer_no')
            ->limit(200)->get()->map(fn ($t) => $this->present($uid, $t))->all();
    }

    public function detail(?string $uid, string $transferId): array
    {
        $t = $this->transferQuery()->where('t.id', $transferId)->first();
        $current = Authz::requestedShop($uid);
        $sees = $t && ($current !== null
            ? in_array($current, [$t->from_shop_id, $t->to_shop_id], true) && $this->canAct($uid, $current)
            : $this->canAct($uid, $t->from_shop_id) || $this->canAct($uid, $t->to_shop_id));
        if (! $sees) {
            throw new AuthorizationException('permission denied');
        }

        $lines = DB::table('stock_transfer_items')->where('transfer_id', $transferId)->orderBy('product_name')->orderBy('id')->get()
            ->groupBy(fn ($i) => $i->from_product_id.'|'.$i->variant_label)
            ->map(function ($group) use ($t) {
                $first = $group->first();
                $line = [
                    'product_name' => $first->product_name,
                    'variant_label' => $first->variant_label,
                    'quantity' => $group->count(),
                    'total_cost' => (float) $group->sum('cost_price'),
                    'identifiers' => $group->pluck('identifier')->filter()->values()->all(),
                    'receives_as' => null,
                ];
                // Shown before receiving, so a wrong match is noticed in time.
                if ($t->status === 'sent') {
                    $match = $this->findProductIn($t->to_shop_id, Product::withoutShopScope()->find($first->from_product_id));
                    $line['receives_as'] = $match ? $match->name : 'New product';
                }

                return $line;
            })->values()->all();

        return $this->present($uid, $t) + ['items' => $lines];
    }

    private function transferQuery()
    {
        return DB::table('stock_transfers as t')
            ->leftJoin('shops as f', 'f.id', '=', 't.from_shop_id')
            ->leftJoin('shops as d', 'd.id', '=', 't.to_shop_id')
            ->leftJoin('profiles as ps', 'ps.user_id', '=', 't.sent_by')
            ->leftJoin('profiles as pr', 'pr.user_id', '=', 't.received_by')
            ->leftJoin('profiles as pc', 'pc.user_id', '=', 't.cancelled_by')
            ->select('t.*', 'f.name as from_shop_name', 'd.name as to_shop_name',
                'ps.full_name as sent_by_name', 'pr.full_name as received_by_name', 'pc.full_name as cancelled_by_name');
    }

    private function present(?string $uid, object $t): array
    {
        $time = fn ($v) => $v ? \Carbon\Carbon::parse($v, config('app.timezone'))->toIso8601String() : null;
        $current = Authz::requestedShop($uid);
        $mayReceive = $t->status === 'sent' && ($current === null || $current === $t->to_shop_id) && $this->canAct($uid, $t->to_shop_id);
        $mayCancel = $t->status === 'sent' && ($current === null
            ? $this->canAct($uid, $t->from_shop_id) || $this->canAct($uid, $t->to_shop_id)
            : $this->canAct($uid, $current));

        return [
            'id' => $t->id,
            'transfer_no' => $t->transfer_no,
            'status' => $t->status,
            'from_shop_id' => $t->from_shop_id,
            'to_shop_id' => $t->to_shop_id,
            'from_shop_name' => $t->from_shop_name,
            'to_shop_name' => $t->to_shop_name,
            'total_qty' => (int) $t->total_qty,
            'total_cost' => (float) $t->total_cost,
            'note' => $t->note,
            'sent_by_name' => $t->sent_by_name,
            'sent_at' => $time($t->sent_at),
            'received_by_name' => $t->received_by_name,
            'received_at' => $time($t->received_at),
            'cancelled_by_name' => $t->cancelled_by_name,
            'cancelled_at' => $time($t->cancelled_at),
            'cancel_reason' => $t->cancel_reason,
            'can_receive' => $mayReceive,
            'can_cancel' => $mayCancel,
        ];
    }

    private function allowedAnywhere(?string $uid): bool
    {
        return $uid && (Authz::isSuperAdmin($uid)
            || DB::table('user_shop_roles')->where('user_id', $uid)->whereIn('role', self::SEND_ROLES)->exists());
    }

    private function canAct(?string $uid, string $shopId): bool
    {
        return $uid && (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $shopId, self::SEND_ROLES));
    }

    /** Act for this shop: allowed by role, and not from inside a different shop. */
    private function authorizeShop(?string $uid, string $shopId): void
    {
        $current = Authz::requestedShop($uid);
        if ($shopId === '' || ($current !== null && $current !== $shopId) || ! $this->canAct($uid, $shopId)) {
            throw new AuthorizationException('You cannot do this for that shop.');
        }
    }

    private function pending(string $transferId): object
    {
        $transfer = DB::table('stock_transfers')->where('id', $transferId)->lockForUpdate()->first();
        if (! $transfer) {
            throw new \RuntimeException('Transfer not found.');
        }
        if ($transfer->status !== 'sent') {
            throw new \RuntimeException("This transfer was already {$transfer->status}.");
        }

        return $transfer;
    }

    private function pickUnits(string $from, array $lines): \Illuminate\Support\Collection
    {
        $picked = collect();

        foreach ($lines as $line) {
            $base = StockItem::withoutShopScope()->where('shop_id', $from)->where('status', 'in_stock')
                ->whereNotIn('id', $picked->pluck('id')->all() ?: ['-']);

            if (! empty($line['stock_item_id'])) {
                $unit = $base->where('id', $line['stock_item_id'])->lockForUpdate()->first();
                if (! $unit) {
                    throw new \RuntimeException('One of the selected units is no longer in stock.');
                }
                $picked->push($unit);

                continue;
            }

            $quantity = (int) ($line['quantity'] ?? 0);
            $product = Product::withoutShopScope()->where('shop_id', $from)->where('id', $line['product_id'] ?? null)->first();
            if (! $product || $quantity < 1) {
                throw new \RuntimeException('Choose a product and a quantity of at least 1.');
            }
            if (in_array($product->track_type, ['imei', 'serial'], true)) {
                throw new \RuntimeException("Select the IMEI/serial units of \"{$product->name}\".");
            }
            $variant = $line['variant_id'] ?? null;
            // Lots that expire first leave first, as at the counter.
            $units = $base->where('product_id', $product->id)
                ->when($variant, fn ($q) => $q->where('variant_id', $variant), fn ($q) => $q->whereNull('variant_id'))
                ->orderByRaw('(SELECT b.expiry_date FROM inventory_batches b WHERE b.id = stock_items.batch_id) IS NULL')
                ->orderByRaw('(SELECT b.expiry_date FROM inventory_batches b WHERE b.id = stock_items.batch_id)')
                ->orderBy('created_at')->orderBy('id')->limit($quantity)->lockForUpdate()->get();
            if ($units->count() < $quantity) {
                throw new \RuntimeException("Only {$units->count()} of \"{$product->name}\" in stock.");
            }
            $picked = $picked->concat($units);
        }

        if ($picked->count() > 2000) {
            throw new \RuntimeException('Send at most 2000 units in one transfer.');
        }

        return $picked;
    }

    /** Change a unit's status in its own shop, with its history rows. */
    private function move(StockItem $unit, string $status, string $type, string $transferId, string $note, ?string $uid): void
    {
        StockUnitLedger::muted(fn () => StockItem::withoutShopScope()->where('id', $unit->id)->update(['status' => $status]));
        StockUnitLedger::record($unit, $type, 'stock_transfer', $transferId, $type === 'transfer_in' ? 1 : 0, $type === 'transfer_out' ? 1 : 0, $note);
        $this->movement($unit, $type, $transferId, $note, $uid);
    }

    private function movement(StockItem $unit, string $type, string $transferId, string $note, ?string $uid): void
    {
        StockMovement::create([
            'shop_id' => $unit->shop_id,
            'stock_item_id' => $unit->id,
            'product_id' => $unit->product_id,
            'variant_id' => $unit->variant_id,
            'movement_type' => $type,
            'reference_type' => 'stock_transfer',
            'reference_id' => $transferId,
            'quantity' => 1,
            'note' => $note,
            'created_by' => $uid,
        ]);
    }

    /** The unit as it joins the receiving shop. A unit coming back reuses its own record. */
    private function arrive(string $shopId, Product $product, StockItem $source, ?string $variantId, ?string $batchId): StockItem
    {
        $details = [
            'variant_id' => $variantId,
            'batch_id' => $batchId,
            'cost_price' => $source->cost_price,
            'warranty_start_date' => $source->getRawOriginal('warranty_start_date'),
            'warranty_end_date' => $source->getRawOriginal('warranty_end_date'),
            'color' => $source->color,
        ];
        $identifiers = array_values(array_filter([$source->imei1, $source->imei2, $source->serial_number]));

        if ($identifiers) {
            $same = StockItem::withoutShopScope()->where('shop_id', $shopId)
                ->where(fn ($q) => $q->whereIn('imei1', $identifiers)->orWhereIn('imei2', $identifiers)->orWhereIn('serial_number', $identifiers))
                ->lockForUpdate()->get();
            if ($same->whereIn('status', ['in_stock', 'reserved', 'service_pending', 'damaged'])->isNotEmpty()) {
                throw new \RuntimeException("{$identifiers[0]} is already recorded in the receiving shop.");
            }
            $back = $same->first(fn ($u) => $u->status === 'transferred' && $u->product_id === $product->id);
            if ($back) {
                StockUnitLedger::muted(fn () => StockItem::withoutShopScope()->where('id', $back->id)->update($details + ['status' => 'in_stock']));

                return StockItem::withoutShopScope()->find($back->id);
            }
        }

        // Counted units carry the product's barcode, so use the receiving product's.
        $barcode = $identifiers ? $source->barcode : ($product->barcode ?: ($product->product_code ?: $source->barcode));

        return StockUnitLedger::muted(fn () => StockItem::create($details + [
            'shop_id' => $shopId,
            'product_id' => $product->id,
            'imei1' => $source->imei1,
            'imei2' => $source->imei2,
            'serial_number' => $source->serial_number,
            'barcode' => (string) $barcode,
            'status' => 'in_stock',
        ]));
    }

    /** The receiving shop's product for one of the sender's, if it has one. */
    private function findProductIn(string $shopId, ?Product $source): ?Product
    {
        if (! $source) {
            return null;
        }
        $mine = fn () => Product::withoutShopScope()->where('shop_id', $shopId);

        // Matched by an earlier transfer, in either direction.
        $earlier = DB::table('stock_transfer_items as i')->join('stock_transfers as t', 't.id', '=', 'i.transfer_id')
            ->where('t.status', 'received')->where('t.to_shop_id', $shopId)->where('i.from_product_id', $source->id)
            ->orderByDesc('t.received_at')->value('i.to_product_id')
            ?: DB::table('stock_transfer_items as i')->join('stock_transfers as t', 't.id', '=', 'i.transfer_id')
                ->where('t.status', 'received')->where('t.from_shop_id', $shopId)->where('i.to_product_id', $source->id)
                ->orderByDesc('t.received_at')->value('i.from_product_id');

        return ($earlier ? $mine()->where('id', $earlier)->first() : null)
            ?? ($source->barcode !== '' ? $mine()->where('barcode', $source->barcode)->first() : null)
            ?? $mine()->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($source->name))])->first();
    }

    private function productIn(string $shopId, string $sourceId): Product
    {
        $source = Product::withoutShopScope()->findOrFail($sourceId);
        $match = $this->findProductIn($shopId, $source);

        if ($match) {
            if ($match->track_type !== $source->track_type) {
                throw new \RuntimeException("\"{$match->name}\" is tracked differently in the two shops (IMEI/serial/quantity). Make them the same, then receive.");
            }
            if ($match->status !== 'active') {
                $match->status = 'active';
                $match->save();
            }

            return $match;
        }

        $copy = collect($source->getAttributes())
            ->except(['id', 'shop_id', 'category_id', 'brand_id', 'unit_id', 'item_code', 'product_code', 'created_at', 'updated_at'])
            ->all();
        $mine = Product::withoutShopScope()->where('shop_id', $shopId);
        if ($copy['sku'] !== '' && (clone $mine)->where('sku', $copy['sku'])->exists()) {
            $copy['sku'] = '';
        }
        // Keep the code printed on labels when the receiving shop has not used it.
        if ($source->product_code && ! (clone $mine)->where('product_code', $source->product_code)->exists()) {
            $copy['product_code'] = $source->product_code;
        }

        $product = new Product;
        // Raw attributes, so stored JSON is not encoded a second time.
        $product->setRawAttributes($copy + [
            'id' => (string) Str::uuid7(),
            'shop_id' => $shopId,
            'category_id' => $this->categoryIn($shopId, $source->category_id),
            'brand_id' => $this->brandIn($shopId, $source->brand_id),
            'unit_id' => $this->unitIn($shopId, $source->unit_id),
        ]);
        $product->status = 'active';
        $product->save();

        return $product;
    }

    private function categoryIn(string $shopId, ?string $sourceId, int $depth = 0): ?string
    {
        $source = $sourceId ? Category::withoutShopScope()->find($sourceId) : null;
        if (! $source) {
            return null;
        }
        $mine = Category::withoutShopScope()->where('shop_id', $shopId)->whereRaw('LOWER(name) = ?', [mb_strtolower($source->name)])->first();

        return $mine?->id ?? Category::create([
            'shop_id' => $shopId,
            'name' => $source->name,
            'parent_id' => $depth < 3 ? $this->categoryIn($shopId, $source->parent_id, $depth + 1) : null,
        ])->id;
    }

    private function brandIn(string $shopId, ?string $sourceId): ?string
    {
        $source = $sourceId ? Brand::withoutShopScope()->find($sourceId) : null;
        if (! $source) {
            return null;
        }
        $mine = Brand::withoutShopScope()->where('shop_id', $shopId)->whereRaw('LOWER(name) = ?', [mb_strtolower($source->name)])->first();

        return $mine?->id ?? Brand::create(['shop_id' => $shopId, 'name' => $source->name, 'logo_url' => $source->logo_url])->id;
    }

    private function unitIn(string $shopId, ?string $unitId): ?string
    {
        $unit = $unitId ? DB::table('units_of_measure')->where('id', $unitId)->first() : null;
        if (! $unit) {
            return null;
        }
        if ($unit->shop_id === null) {
            return $unit->id;
        }

        return DB::table('units_of_measure')->where('shop_id', $shopId)->where('code', $unit->code)->value('id');
    }

    private function variantIn(string $shopId, Product $product, string $sourceId): ?string
    {
        $source = ProductVariant::withoutShopScope()->find($sourceId);
        if (! $source) {
            return null;
        }
        $same = function ($query, array $columns) use ($source) {
            foreach ($columns as $c) {
                $source->{$c} === null ? $query->whereNull($c) : $query->where($c, $source->{$c});
            }

            return $query;
        };

        $mine = $same(ProductVariant::withoutShopScope()->where('shop_id', $shopId)->where('product_id', $product->id),
            ['color', 'ram', 'storage', 'version', 'capacity', 'is_official'])->first();
        if ($mine) {
            return $mine->id;
        }

        $groupId = null;
        if ($source->variant_group_id && ($group = VariantGroup::withoutShopScope()->find($source->variant_group_id))) {
            $groupId = $same(VariantGroup::withoutShopScope()->where('shop_id', $shopId)->where('product_id', $product->id),
                ['ram', 'storage', 'version', 'capacity', 'is_official'])->value('id')
                ?? VariantGroup::create(['shop_id' => $shopId, 'product_id' => $product->id]
                    + collect($group->getAttributes())->except(['id', 'shop_id', 'product_id', 'created_at'])->all())->id;
        }

        return ProductVariant::create(['shop_id' => $shopId, 'product_id' => $product->id, 'variant_group_id' => $groupId]
            + collect($source->getAttributes())->except(['id', 'shop_id', 'product_id', 'variant_group_id', 'created_at'])->all())->id;
    }

    private function batchIn(?string $uid, string $shopId, Product $product, string $sourceId): ?string
    {
        $source = InventoryBatch::withoutShopScope()->find($sourceId);
        if (! $source) {
            return null;
        }
        $expiry = $source->getRawOriginal('expiry_date');
        $mine = InventoryBatch::withoutShopScope()->where('shop_id', $shopId)->where('product_id', $product->id)
            ->where('batch_number', $source->batch_number)
            ->when($expiry, fn ($q) => $q->where('expiry_date', $expiry), fn ($q) => $q->whereNull('expiry_date'))
            ->first();

        return $mine?->id ?? InventoryBatch::create([
            'shop_id' => $shopId,
            'product_id' => $product->id,
            'batch_number' => $source->batch_number,
            'manufacturing_date' => $source->getRawOriginal('manufacturing_date'),
            'expiry_date' => $expiry,
            'unit_cost' => $source->unit_cost,
            'quantity_received' => 0,
            'status' => 'active',
            'created_by' => $uid,
        ])->id;
    }

    private function identifier(StockItem $unit): ?string
    {
        return $unit->imei1 ?: ($unit->serial_number ?: null);
    }

    private function variantLabel(?ProductVariant $v): ?string
    {
        if (! $v) {
            return null;
        }

        return collect([$v->ram, $v->storage, $v->capacity, $v->version, $v->color])->filter()->implode(' / ') ?: null;
    }
}
