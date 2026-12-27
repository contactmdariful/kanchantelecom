<?php

namespace App\Services\Purchasing;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\InventoryBatch;
use App\Models\InventoryLedger;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\RpcErrorLog;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierPurchaseBalance;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\BdDate;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Faithful port of update_quick_purchase(_purchase_id uuid, _payload jsonb).
 * A full "reverse old financial impact, delete the old line/stock data,
 * then re-apply from the new payload exactly like create_quick_purchase"
 * cycle, inside one transaction.
 *
 * Guards (both refuse the whole edit, checked before anything is
 * touched): the "sold stock guard" - any of the purchase's own
 * stock_items already sold/returned/damaged (status <> 'in_stock')
 * refuses the edit outright; the "expiry batch guard" - any
 * inventory_ledger row referencing this purchase with quantity_out > 0
 * (i.e. stock from an expiry-tracked batch of this purchase has
 * already moved) also refuses it. Neither guard is about the NEW
 * payload - both look at what has happened to the OLD purchase's stock
 * since it was created.
 *
 * inventory_ledger trigger note: the original temporarily disables two
 * named Postgres triggers (trg_inv_ledger_no_delete/trg_inv_ledger_no_
 * update) that otherwise make the ledger append-only, so it can delete
 * this purchase's old ledger rows and rewrite history. Those two
 * triggers were never created in the MySQL schema (inventory_ledger's
 * migration carries no equivalent trigger at all - confirmed via its
 * migration file), so there is nothing to disable/re-enable here: the
 * DELETE below just runs directly. This is a disclosed, inherited
 * schema-migration gap (the append-only protection itself did not
 * carry over), not something this port silently "fixes" by adding a
 * MySQL trigger of its own.
 *
 * supplier_purchase_balances.outstanding_amount: a GENERATED ALWAYS
 * column in the original Postgres schema (purchase_total -
 * paid_amount), migrated to MySQL as a plain nullable column with no
 * generation (confirmed via information_schema on both sides). The
 * original function's own SQL never assigns to this column either -
 * its value is a side effect of the Postgres column definition,
 * invisible to this function's logic - so, matching
 * CreateQuickPurchaseService and the pre-existing EditPurchaseService/
 * CancelPurchaseService precedent, this port does not write it either.
 */
class UpdateQuickPurchaseService
{
    public function __construct(private InventoryService $inventory) {}

    public function run(?string $uid, string $purchaseId, array $payload): string
    {
        $step = 'init';
        $shopId = null;

        try {
            if (! $uid) {
                abort(403, 'Not authenticated');
            }

            $step = 'load_purchase';
            $p = Purchase::withoutShopScope()->where('id', $purchaseId)->lockForUpdate()->first();
            if (! $p) {
                abort(404, 'Purchase not found');
            }
            $shopId = $p->shop_id;
            $ref = (! empty($payload['reference_no']) ? (string) $payload['reference_no'] : null)
                ?? $p->reference_no ?? $p->invoice_no;

            if (! (Authz::isSuperAdmin($uid) || Authz::isShopMember($uid, $shopId))) {
                abort(403, 'Access denied for this shop');
            }
            if ($p->status === 'cancelled') {
                abort(422, 'Cannot edit a cancelled purchase');
            }

            $step = 'sold_stock_guard';
            $soldCount = StockItem::withoutShopScope()->where('purchase_id', $purchaseId)->where('status', '<>', 'in_stock')->count();
            if ($soldCount > 0) {
                abort(422, "Cannot edit: {$soldCount} item(s) from this purchase have already been sold, returned, damaged or moved to another shop.");
            }

            $step = 'expiry_batch_guard';
            $batchOutCount = InventoryLedger::withoutShopScope()
                ->where('reference_type', 'purchase')->where('reference_id', $purchaseId)
                ->where('quantity_out', '>', 0)->count();
            if ($batchOutCount > 0) {
                abort(422, 'Cannot edit: stock from this expiry-tracked purchase has already been sold or moved.');
            }

            $step = 'supplier_lookup';
            $supplierId = ! empty($payload['supplier_id']) ? (string) $payload['supplier_id'] : $p->supplier_id;
            $supplierName = Supplier::withoutShopScope()->where('id', $supplierId)->where('shop_id', $shopId)->value('name');
            if ($supplierName === null) {
                abort(404, 'Supplier not found in shop');
            }
            $isOpeningStock = mb_strtolower(trim($supplierName)) === 'opening stock';

            $items = $payload['items'] ?? [];
            if (! is_array($items) || count($items) === 0) {
                abort(422, 'At least one line item is required');
            }

            $date = $payload['date'] ?? BdDate::today();
            $notes = $payload['notes'] ?? null;
            $otherCharges = (float) ($payload['other_charges'] ?? 0);
            $overallDiscount = (float) ($payload['overall_discount'] ?? 0);
            $payments = $payload['payments'] ?? [];
            if (! is_array($payments)) {
                $payments = [];
            }

            return DB::transaction(function () use (
                &$step, $uid, $purchaseId, $p, $shopId, $supplierId, $isOpeningStock, $items,
                $date, $ref, $notes, $otherCharges, $overallDiscount, $payments
            ) {
                // Reversing a payment is "delete its transactions row(s)", not
                // a manual balance increment: accounts.current_balance is
                // fully derived (see DerivesAccountBalance/SyncsAccountBalance)
                // -- Transaction::delete() on each MODEL instance (never a
                // mass query-builder delete, which fires no model events)
                // triggers the account's recompute-from-ledger exactly like
                // CancelPurchaseService's own payment-reversal does.
                $step = 'reverse_payments';
                Transaction::withoutShopScope()
                    ->whereIn('reference_type', ['purchase', 'purchase_edit'])->where('reference_id', $purchaseId)
                    ->get()
                    ->each(fn (Transaction $tx) => $tx->delete());
                SupplierPayment::withoutShopScope()->where('purchase_id', $purchaseId)->delete();

                $step = 'reverse_supplier_balance';
                SupplierPurchaseBalance::withoutShopScope()
                    ->where('shop_id', $shopId)->where('supplier_id', $p->supplier_id)
                    ->update([
                        'purchase_total' => DB::raw('GREATEST(purchase_total - ('.(float) $p->total_amount.'), 0)'),
                        'paid_amount' => DB::raw('GREATEST(paid_amount - ('.(float) $p->paid_amount.'), 0)'),
                        'updated_at' => now(),
                    ]);

                $step = 'reverse_stock';
                // See class docblock: no MySQL triggers exist on inventory_ledger
                // to disable here (the original's trigger-disable step has
                // nothing to do on this schema).
                // Only this purchase's own lots are candidates for removal; the
                // original deleted every unreferenced lot of the whole shop.
                $oldBatchIds = InventoryLedger::withoutShopScope()->where('reference_type', 'purchase')->where('reference_id', $purchaseId)->whereNotNull('batch_id')->pluck('batch_id')
                    ->merge(StockItem::withoutShopScope()->where('purchase_id', $purchaseId)->whereNotNull('batch_id')->pluck('batch_id'))
                    ->unique()->values()->all();
                InventoryLedger::withoutShopScope()->where('reference_type', 'purchase')->where('reference_id', $purchaseId)->delete();

                StockMovement::withoutShopScope()->where('reference_type', 'purchase')->where('reference_id', $purchaseId)->delete();
                // The purchase's ledger rows were just removed and the units are
                // recreated below, so these deletes must not log a stock-out.
                \App\Services\Inventory\StockUnitLedger::muted(
                    fn () => StockItem::withoutShopScope()->where('purchase_id', $purchaseId)->delete()
                );
                PurchaseItem::withoutShopScope()->where('purchase_id', $purchaseId)->delete();

                InventoryBatch::withoutShopScope()->where('shop_id', $shopId)->whereIn('id', $oldBatchIds)->get()
                    ->each(function (InventoryBatch $batch) {
                        if (! StockItem::withoutShopScope()->where('batch_id', $batch->id)->exists()
                            && ! InventoryLedger::withoutShopScope()->where('batch_id', $batch->id)->exists()) {
                            $batch->delete();
                        }
                    });

                $step = 'totals_calc';
                $linesTotal = 0.0;
                foreach ($items as $item) {
                    $qty = (int) ($item['quantity'] ?? 0);
                    $linesTotal += $qty * (float) ($item['unit_cost'] ?? 0)
                        - (float) ($item['discount'] ?? 0)
                        + (float) ($item['tax'] ?? 0);
                }
                $grand = $linesTotal + $otherCharges - $overallDiscount;

                $paid = 0.0;
                $primaryAccount = null;
                if ($isOpeningStock) {
                    $payments = [];
                    $paid = $grand;
                } else {
                    $step = 'payments_validate';
                    [$paid, $primaryAccount] = $this->validatePayments($payments, $shopId);
                    if ($paid > $grand + 0.001) {
                        abort(422, "Total paid ({$paid}) exceeds grand total ({$grand})");
                    }
                }

                $step = 'purchase_update';
                $oldTotal = (float) $p->total_amount;
                $oldPaid = (float) $p->paid_amount;
                $oldDate = $p->date->format('Y-m-d');
                $p->supplier_id = $supplierId;
                $p->date = $date;
                $p->reference_no = $ref;
                $p->invoice_no = $p->invoice_no ?? $ref;
                $p->notes = $notes;
                $p->other_charges = $otherCharges;
                $p->overall_discount = $overallDiscount;
                $p->total_amount = $grand;
                $p->paid_amount = $paid;
                $p->due_amount = max($grand - $paid, 0);
                $p->payment_account_id = $primaryAccount;
                $p->save();

                $lineNo = 0;
                foreach ($items as $item) {
                    $step = 'product_lookup';
                    $product = Product::withoutShopScope()->where('id', $item['product_id'] ?? null)->where('shop_id', $shopId)->first();
                    if (! $product) {
                        abort(404, "Product {$item['product_id']} not in shop");
                    }

                    $qty = (int) ($item['quantity'] ?? 0);
                    if ($qty <= 0) {
                        continue;
                    }
                    $prodBarcode = (! empty($product->barcode)) ? $product->barcode : 'UNIT';
                    $unitCost = (float) ($item['unit_cost'] ?? 0);
                    $lineNo++;

                    $batchId = null;
                    if ($product->has_expiry) {
                        $batchId = $this->createBatchAndLedger($uid, $shopId, $product, $item, $qty, $unitCost, $ref, $lineNo, $purchaseId, 'Purchase edit', $date);
                    }

                    $step = 'purchase_item_insert';
                    PurchaseItem::create([
                        'shop_id' => $shopId,
                        'purchase_id' => $purchaseId,
                        'product_id' => $product->id,
                        'batch_id' => $batchId,
                        'variant_id' => $item['variant_id'] ?? null,
                        'quantity' => $qty,
                        'unit_cost' => $unitCost,
                        'discount' => (float) ($item['discount'] ?? 0),
                        'tax' => (float) ($item['tax'] ?? 0),
                        'total_cost' => $qty * $unitCost - (float) ($item['discount'] ?? 0) + (float) ($item['tax'] ?? 0),
                    ]);

                    $entries = $item['entries'] ?? [];
                    if (! is_array($entries)) {
                        $entries = [];
                    }

                    if (in_array($product->track_type, ['imei', 'serial'], true) && count($entries) > 0) {
                        $step = 'stock_items_tracked_insert';
                        foreach ($entries as $entry) {
                            $this->createTrackedStockItem($shopId, $product, $item, $entry, $unitCost, $prodBarcode, $date, $purchaseId, $uid, 'Purchase edit', $batchId);
                        }
                    } else {
                        $step = 'stock_items_bulk_insert';
                        for ($i = 0; $i < $qty; $i++) {
                            $this->createBulkStockItem($shopId, $product, $item, $unitCost, $prodBarcode, $purchaseId, $uid, 'Purchase edit', $batchId);
                        }
                    }
                }

                $step = 'supplier_balance_upsert';
                $this->upsertSupplierBalance($shopId, $supplierId, $grand, $paid);

                if ($paid > 0 && ! $isOpeningStock) {
                    $step = 'supplier_payment_insert';
                    $this->postSupplierPayments($shopId, $supplierId, $purchaseId, $payments, $date, $ref, $uid, 'Purchase payment (edited)');
                }

                $step = 'audit_log_insert';
                AuditLog::create([
                    'shop_id' => $shopId,
                    'user_id' => $uid,
                    'action' => 'edit',
                    'entity_type' => 'purchase',
                    'entity_id' => $purchaseId,
                    'details' => [
                        'old' => ['total' => $oldTotal, 'paid' => $oldPaid, 'date' => $oldDate],
                        'new' => ['total' => $grand, 'paid' => $paid, 'date' => $date],
                        'reference_no' => $ref,
                    ],
                ]);

                return $purchaseId;
            });
        } catch (\Throwable $e) {
            try {
                RpcErrorLog::create([
                    'rpc_name' => 'update_quick_purchase',
                    'step' => $step,
                    'shop_id' => $shopId,
                    'user_id' => $uid,
                    'sqlstate' => null,
                    'error_message' => $e->getMessage(),
                    'error_detail' => null,
                    'error_hint' => null,
                    'context' => null,
                    'payload' => $payload,
                ]);
            } catch (\Throwable) {
                // mirrors the original's own "swallow logging failures" EXCEPTION WHEN OTHERS NULL block
            }
            throw $e;
        }
    }

    /**
     * @return array{0: float, 1: ?string}
     */
    private function validatePayments(array $payments, string $shopId): array
    {
        $paid = 0.0;
        $primaryAccount = null;
        $seenAccounts = [];

        foreach ($payments as $split) {
            $splitAccount = ! empty($split['account_id']) ? (string) $split['account_id'] : null;
            $splitAmount = (float) ($split['amount'] ?? 0);

            if ($splitAccount === null) {
                abort(422, 'Payment split is missing an account');
            }
            if ($splitAmount <= 0) {
                abort(422, 'Payment split amount must be greater than zero');
            }
            if (in_array($splitAccount, $seenAccounts, true)) {
                abort(422, 'The same payment account is used more than once');
            }

            $account = Account::withoutShopScope()
                ->where('id', $splitAccount)->where('shop_id', $shopId)
                ->where(DB::raw("COALESCE(status, 'active')"), 'active')
                ->lockForUpdate()
                ->first();

            if (! $account) {
                abort(422, "Payment account {$splitAccount} is not available for this shop");
            }
            $balance = (float) ($account->current_balance ?? 0);
            if ($splitAmount > $balance + 0.001) {
                abort(422, "insufficient_account_balance: {$account->name} has {$balance}, needs {$splitAmount}");
            }

            $seenAccounts[] = $splitAccount;
            $paid += $splitAmount;
            if ($primaryAccount === null) {
                $primaryAccount = $splitAccount;
            }
        }

        return [$paid, $primaryAccount];
    }

    private function createBatchAndLedger(
        ?string $uid, string $shopId, Product $product, array $item,
        int $qty, float $unitCost, string $ref, int $lineNo, string $purchaseId, string $noteLabel, string $date
    ): string {
        [$mfgDate, $expiryDate] = \App\Services\Inventory\ExpiryDates::resolve(
            $product, $item['manufacturing_date'] ?? null, $item['expiry_date'] ?? null, $date
        );
        $batchNumber = ! empty($item['batch_number']) ? trim($item['batch_number']) : null;
        if ($batchNumber === null || $batchNumber === '') {
            $batchNumber = "{$ref}-L{$lineNo}";
        }

        $batch = InventoryBatch::create([
            'shop_id' => $shopId,
            'product_id' => $product->id,
            'batch_number' => $batchNumber,
            'manufacturing_date' => $mfgDate,
            'expiry_date' => $expiryDate,
            'unit_cost' => $unitCost,
            'quantity_received' => $qty,
            'status' => 'active',
            'notes' => "{$noteLabel} {$ref}",
            'created_by' => $uid,
        ]);

        $this->inventory->recordLedgerMovement(
            $uid, $shopId, $product->id, 'purchase',
            (float) $qty, 0.0, $unitCost,
            'purchase', $purchaseId,
            "{$noteLabel} {$ref} batch {$batchNumber}",
            $batch->id, null,
        );

        return $batch->id;
    }

    /**
     * NOTE: unlike create_quick_purchase (which defaults a tracked
     * entry's warranty start to the purchase date when the product has
     * a warranty_duration_months but the entry gives no explicit start
     * date), the original update_quick_purchase's tracked-entry branch
     * applies the warranty-duration default unconditionally whenever
     * the product has one, WITHOUT first checking for an explicit
     * v_ws_start/v_ws_end on the entry itself (v_ws_start/v_ws_end are
     * reset to NULL at the top of each loop iteration and only ever
     * set from the product's warranty_duration_months - the entry's
     * own warranty_start_date/warranty_end_date keys are never read in
     * this function, unlike create_quick_purchase). Reproduced exactly:
     * this port does NOT read $entry['warranty_start_date'/'warranty_end_date'] here.
     */
    private function createTrackedStockItem(
        string $shopId, Product $product, array $item, array $entry,
        float $unitCost, string $prodBarcode, string $date, string $purchaseId, ?string $uid, string $noteLabel, ?string $batchId = null
    ): void {
        $code = $entry['imei1'] ?? $entry['imei'] ?? $entry['serial_number'] ?? $entry['serial'] ?? $entry['code'] ?? null;
        $code = ($code !== null && trim((string) $code) !== '') ? $code : null;

        $wsStart = null;
        $wsEnd = null;
        if ($product->warranty_duration_months) {
            $wsStart = $date;
            $wsEnd = date('Y-m-d', strtotime("{$date} +{$product->warranty_duration_months} months"));
        }

        $stockItem = StockItem::create([
            'shop_id' => $shopId,
            'product_id' => $product->id,
            'variant_id' => $item['variant_id'] ?? null,
            'purchase_id' => $purchaseId,
            'batch_id' => $batchId,
            'cost_price' => $unitCost,
            'barcode' => $code ?? $prodBarcode,
            'imei1' => $product->track_type === 'imei' ? $code : null,
            'serial_number' => $product->track_type === 'serial' ? $code : null,
            'warranty_start_date' => $wsStart,
            'warranty_end_date' => $wsEnd,
            'status' => 'in_stock',
        ]);

        StockMovement::create([
            'shop_id' => $shopId,
            'stock_item_id' => $stockItem->id,
            'product_id' => $product->id,
            'movement_type' => 'purchase_in',
            'reference_type' => 'purchase',
            'reference_id' => $purchaseId,
            'quantity' => 1,
            'note' => $noteLabel,
            'created_by' => $uid,
        ]);
    }

    private function createBulkStockItem(
        string $shopId, Product $product, array $item, float $unitCost,
        string $prodBarcode, string $purchaseId, ?string $uid, string $noteLabel, ?string $batchId = null
    ): void {
        $stockItem = StockItem::create([
            'shop_id' => $shopId,
            'product_id' => $product->id,
            'variant_id' => $item['variant_id'] ?? null,
            'purchase_id' => $purchaseId,
            'batch_id' => $batchId,
            'cost_price' => $unitCost,
            'barcode' => $prodBarcode,
            'status' => 'in_stock',
        ]);

        StockMovement::create([
            'shop_id' => $shopId,
            'stock_item_id' => $stockItem->id,
            'product_id' => $product->id,
            'movement_type' => 'purchase_in',
            'reference_type' => 'purchase',
            'reference_id' => $purchaseId,
            'quantity' => 1,
            'note' => $noteLabel,
            'created_by' => $uid,
        ]);
    }

    private function upsertSupplierBalance(string $shopId, string $supplierId, float $grand, float $paid): void
    {
        $updated = SupplierPurchaseBalance::withoutShopScope()
            ->where('shop_id', $shopId)->where('supplier_id', $supplierId)
            ->update([
                'purchase_total' => DB::raw('purchase_total + ('.$grand.')'),
                'paid_amount' => DB::raw('paid_amount + ('.$paid.')'),
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            SupplierPurchaseBalance::withoutShopScope()->create([
                'shop_id' => $shopId,
                'supplier_id' => $supplierId,
                'purchase_total' => $grand,
                'paid_amount' => $paid,
            ]);
        }
    }

    private function postSupplierPayments(
        string $shopId, string $supplierId, string $purchaseId, array $payments,
        string $date, string $ref, ?string $uid, string $noteLabel
    ): void {
        foreach ($payments as $split) {
            $splitAccount = (string) $split['account_id'];
            $splitAmount = (float) $split['amount'];

            SupplierPayment::create([
                'shop_id' => $shopId,
                'supplier_id' => $supplierId,
                'purchase_id' => $purchaseId,
                'account_id' => $splitAccount,
                'amount' => $splitAmount,
                'date' => $date,
                'note' => $noteLabel,
                'created_by' => $uid,
            ]);

            // See CreateQuickPurchaseService::postSupplierPayments: the
            // original relies on transactions.date's own bd_today() default,
            // not the purchase's own (possibly backdated) date.
            Transaction::create([
                'shop_id' => $shopId,
                'account_id' => $splitAccount,
                'type' => 'debit',
                'amount' => $splitAmount,
                'description' => "Purchase payment {$ref}",
                'reference_type' => 'purchase',
                'reference_id' => $purchaseId,
                'created_by' => $uid,
                'date' => BdDate::today(),
            ]);
            // No manual Account balance write: Transaction::create()'s
            // `created` event (SyncsAccountBalance) already recomputes
            // current_balance from the ledger -- see the reverse_payments
            // step's comment above.
        }
    }
}
