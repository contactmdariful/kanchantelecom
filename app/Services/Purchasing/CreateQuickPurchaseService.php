<?php

namespace App\Services\Purchasing;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\InventoryBatch;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurNumberCounter;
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
 * Faithful port of create_quick_purchase(_payload jsonb). One of the
 * larger mutating RPCs in the system: creates a confirmed purchase, its
 * line items, every physical stock_item/stock_movement row the purchase
 * produces, any expiry-tracked inventory_batches + a ledger movement
 * per batched line, the supplier's running balance, and any supplier
 * payment legs + account debits for the paid portion - all in one
 * transaction, exactly like the original.
 *
 * Authorization: super_admin OR Authz::isShopMember($uid, _payload's
 * shop_id) - NOT gated on an active-shop requirement, but if the caller
 * DOES have an active shop and it differs from the payload's shop_id,
 * refused (unless super_admin) - matching the original's "soft" shop-
 * mismatch guard exactly (it only fires when current_shop_id()
 * resolves to something; a caller with no active shop at all, but who
 * is a member of the payload's shop, is allowed through).
 *
 * "Opening Stock" is a magic supplier name (case/whitespace-insensitive
 * match on 'opening stock'): a purchase against that supplier is always
 * treated as fully paid with payments forced to none, and never
 * generates a supplier_payments/transactions/account-debit entry below
 * - this is the original's own special-case, not a porting addition.
 *
 * Idempotency: the original relies on a Postgres partial unique index
 * ON CONFLICT (shop_id, idempotency_key) WHERE idempotency_key IS NOT
 * NULL to make a concurrent double-submit return the SAME purchase id
 * rather than create two. That index was NOT carried over by the
 * MySQL schema migration (confirmed: no unique index on
 * purchases.idempotency_key here) - a genuine, disclosed, inherited
 * schema gap, the same class of issue as the inventory_drift_alerts
 * partial-unique-index gap found in an earlier session. This port
 * reproduces the common case (the original's own explicit "check
 * first, return existing if found" guard, which fires before this gap
 * would ever matter) but, without the unique index, two truly
 * concurrent duplicate submits could race past the pre-check and both
 * insert - something the original's database-level constraint would
 * have prevented. Not silently "fixed" by adding applicaton-level
 * locking beyond what the original function itself does.
 *
 * batch_id/serial_id of the ledger movement reproduce the original's
 * own call shape (serial_id is always NULL here, matching the
 * original's literal NULL argument).
 */
class CreateQuickPurchaseService
{
    public function __construct(private InventoryService $inventory) {}

    public function run(?string $uid, array $payload): string
    {
        $step = 'init';
        $shopId = (string) ($payload['shop_id'] ?? '');

        try {
            if (! $uid) {
                abort(403, 'Not authenticated');
            }
            if ($shopId === '') {
                abort(422, 'shop_id required');
            }
            if (! (Authz::isSuperAdmin($uid) || Authz::isShopMember($uid, $shopId))) {
                abort(403, 'Access denied for this shop');
            }

            $activeShop = Authz::currentShopId($uid);
            if ($activeShop !== null && $activeShop !== $shopId && ! Authz::isSuperAdmin($uid)) {
                abort(403, "Shop mismatch: purchase shop {$shopId} does not match active shop {$activeShop}");
            }

            $supplierId = (string) ($payload['supplier_id'] ?? '');
            if ($supplierId === '') {
                abort(422, 'supplier_id required');
            }

            $idem = isset($payload['idempotency_key']) ? trim((string) $payload['idempotency_key']) : '';
            $idem = $idem === '' ? null : $idem;

            if ($idem !== null) {
                $step = 'idempotency_check';
                $existing = Purchase::withoutShopScope()->where('shop_id', $shopId)->where('idempotency_key', $idem)->value('id');
                if ($existing !== null) {
                    return $existing;
                }
            }

            $step = 'supplier_lookup';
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
            $ref = isset($payload['reference_no']) && trim((string) $payload['reference_no']) !== ''
                ? (string) $payload['reference_no'] : null;
            $notes = $payload['notes'] ?? null;
            $otherCharges = (float) ($payload['other_charges'] ?? 0);
            $overallDiscount = (float) ($payload['overall_discount'] ?? 0);
            $legacyPaid = (float) ($payload['paid_amount'] ?? 0);
            $legacyAccount = (! empty($payload['payment_account_id'])) ? (string) $payload['payment_account_id'] : null;
            $payments = $payload['payments'] ?? [];
            if (! is_array($payments)) {
                $payments = [];
            }

            return DB::transaction(function () use (
                &$step, $uid, $shopId, $supplierId, $isOpeningStock, $items, $date, $ref, $notes,
                $otherCharges, $overallDiscount, $legacyPaid, $legacyAccount, $payments, $idem
            ) {
                $step = 'reference_no_assign';
                if ($ref === null) {
                    $ref = $this->assignReferenceNo($shopId);
                }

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
                    if (count($payments) === 0 && $legacyPaid > 0 && $legacyAccount !== null) {
                        $payments = [['account_id' => $legacyAccount, 'amount' => $legacyPaid]];
                    }
                    [$paid, $primaryAccount] = $this->validatePayments($payments, $shopId);
                    if ($paid > $grand + 0.001) {
                        abort(422, "Total paid ({$paid}) exceeds grand total ({$grand})");
                    }
                }

                $step = 'purchase_insert';
                $purchaseId = (string) Str::uuid();
                Purchase::withoutShopScope()->insert([
                    'id' => $purchaseId,
                    'shop_id' => $shopId,
                    'supplier_id' => $supplierId,
                    'invoice_no' => $ref,
                    'reference_no' => $ref,
                    'date' => $date,
                    'status' => 'confirmed',
                    'total_amount' => $grand,
                    'paid_amount' => $paid,
                    'due_amount' => max($grand - $paid, 0),
                    'other_charges' => $otherCharges,
                    'overall_discount' => $overallDiscount,
                    'payment_account_id' => $primaryAccount,
                    'notes' => $notes,
                    'created_by' => $uid,
                    'idempotency_key' => $idem,
                ]);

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
                        $batchId = $this->createBatchAndLedger(
                            $uid, $step, $shopId, $product, $item, $qty, $unitCost, $ref, $lineNo, $purchaseId, 'Quick purchase', $date
                        );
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
                            $this->createTrackedStockItem($shopId, $product, $item, $entry, $unitCost, $prodBarcode, $date, $purchaseId, $uid, 'Quick purchase', $batchId);
                        }
                    } else {
                        $step = 'stock_items_bulk_insert';
                        for ($i = 0; $i < $qty; $i++) {
                            $this->createBulkStockItem($shopId, $product, $item, $unitCost, $prodBarcode, $purchaseId, $uid, 'Quick purchase', $batchId);
                        }
                    }
                }

                $step = 'supplier_balance_upsert';
                $this->upsertSupplierBalance($shopId, $supplierId, $grand, $paid);

                if ($paid > 0 && ! $isOpeningStock) {
                    $step = 'supplier_payment_insert';
                    $this->postSupplierPayments($shopId, $supplierId, $purchaseId, $payments, $date, $ref, $uid, 'Quick purchase payment');
                }

                $step = 'audit_log_insert';
                AuditLog::create([
                    'shop_id' => $shopId,
                    'user_id' => $uid,
                    'action' => 'create',
                    'entity_type' => 'purchase',
                    'entity_id' => $purchaseId,
                    'details' => [
                        'reference_no' => $ref,
                        'total' => $grand,
                        'paid' => $paid,
                        'payments' => $payments,
                        'is_opening_stock' => $isOpeningStock,
                    ],
                ]);

                return $purchaseId;
            });
        } catch (\Throwable $e) {
            try {
                RpcErrorLog::create([
                    'rpc_name' => 'create_quick_purchase',
                    'step' => $step,
                    'shop_id' => $shopId !== '' ? $shopId : null,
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
     * @return array{0: float, 1: ?string} [total paid, primary (first) account id]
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

    private function assignReferenceNo(string $shopId): string
    {
        // PurNumberCounter has a composite (shop_id, kind) primary key, not a
        // single `id` -- an Eloquent model instance can't address that for
        // ->update(), so (matching the SupplierPurchaseBalance precedent in
        // CancelPurchaseService/EditPurchaseService) this reads-then-writes
        // via the query builder directly, under a row lock, rather than
        // calling ->update() on a loaded model.
        $query = PurNumberCounter::withoutShopScope()->where('shop_id', $shopId)->where('kind', 'purchase');
        $counter = $query->clone()->lockForUpdate()->first();

        if ($counter) {
            $seq = (int) $counter->next_seq;
            $query->update(['next_seq' => $seq + 1]);
        } else {
            $seq = 1;
            PurNumberCounter::withoutShopScope()->create(['shop_id' => $shopId, 'kind' => 'purchase', 'next_seq' => 2]);
        }

        return 'PUR-'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
    }

    private function createBatchAndLedger(
        ?string $uid, string &$step, string $shopId, Product $product, array $item,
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

    private function createTrackedStockItem(
        string $shopId, Product $product, array $item, array $entry,
        float $unitCost, string $prodBarcode, string $date, string $purchaseId, ?string $uid, string $noteLabel, ?string $batchId = null
    ): void {
        $code = $entry['imei1'] ?? $entry['imei'] ?? $entry['serial_number'] ?? $entry['serial'] ?? $entry['code'] ?? null;
        $code = ($code !== null && trim((string) $code) !== '') ? $code : null;

        $wsStart = ! empty($entry['warranty_start_date']) ? $entry['warranty_start_date'] : null;
        $wsEnd = ! empty($entry['warranty_end_date']) ? $entry['warranty_end_date'] : null;
        if ($wsStart === null && $product->warranty_duration_months) {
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
        $multi = count($payments) > 1;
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
                'note' => $multi ? "{$noteLabel} (split)" : $noteLabel,
                'created_by' => $uid,
            ]);

            // The original's INSERT omits `date`, relying on the column's own
            // `bd_today()` Postgres default (confirmed via information_schema) -
            // NOT the purchase's own (possibly backdated) `date` -- reproduced
            // explicitly since MySQL could not carry that default over.
            Transaction::create([
                'shop_id' => $shopId,
                'account_id' => $splitAccount,
                'type' => 'debit',
                'amount' => $splitAmount,
                'description' => "Purchase payment {$ref}",
                'reference_type' => 'purchase',
                'reference_id' => $purchaseId,
                'created_by' => $uid,
                'date' => \App\Services\BdDate::today(),
            ]);
            // No manual Account balance write: Transaction::create()'s
            // `created` event (SyncsAccountBalance) recomputes
            // current_balance from the ledger (opening_balance + SUM of
            // active transactions) -- see DerivesAccountBalance. A direct
            // query-builder ->update() here would bypass that entirely
            // and silently overwrite the value with something the ledger
            // doesn't support.
        }
    }
}
