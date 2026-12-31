<?php

namespace App\Services\Db;

use App\Services\Authz;
use App\Services\Finance\ChangeDueCollectionAccountService;
use App\Services\Finance\ChangeSalePaymentAccountService;
use App\Services\Finance\CollectCustomerBulkDueService;
use App\Services\Finance\CollectSaleDueService;
use App\Services\Finance\PostCashTransactionService;
use App\Services\Finance\PostExpenseService;
use App\Services\Finance\ReverseDueCollectionService;
use App\Services\Finance\UpdateExpenseService;
use App\Services\Finance\VoidCashTransactionService;
use App\Services\Finance\VoidExpenseService;
use App\Services\Inventory\InvAdjustStockService;
use App\Services\Inventory\InvSetOpeningStockService;
use App\Services\Inventory\MarkItemDamagedService;
use App\Services\Inventory\ScrapDamagedItemService;
use App\Services\PersonalLedger\CreatePersonalLedgerTransactionService;
use App\Services\PersonalLedger\EditPersonalLedgerTransactionService;
use App\Services\PersonalLedger\VoidPersonalLedgerTransactionService;
use App\Services\Purchasing\CancelPurchaseService;
use App\Services\Purchasing\EditPurchaseService;
use App\Services\Reports\AccountStatementService;
use App\Services\Reports\DueAgingReportService;
use App\Services\Reports\ProfitSummaryReportService;
use App\Services\Reports\SalesSummaryReportService;
use App\Services\Returns\ProcessReturnExchangeService;
use App\Services\Returns\VoidReturnExchangeService;
use App\Services\Sales\CancelSaleService;
use App\Services\Sales\CompletePosSaleService;
use App\Services\Sales\EditSaleFinancialService;

/**
 * Dispatches `supabase.rpc('function_name', args)` calls from the frontend
 * to the already-ported Laravel services (Phases 3 & 4), by exact RPC name.
 *
 * This lets ~109 `.rpc()` call sites across the frontend work with ZERO
 * code changes - only the wire-protocol shim in client.ts needs to call
 * POST /api/db/rpc/{name}, and this class routes to the right service.
 *
 * RPCs NOT YET implemented (the original app has ~86 distinct RPC names;
 * this dispatcher covers the ones with an existing Phase 3/4 service) are
 * listed and tracked in docs/frontend-rewiring-notes.md - calling one of
 * those returns a clear 501 "not yet implemented" error rather than a
 * silent failure, so it's obvious in testing/QA exactly what's missing.
 */
class RpcDispatcher
{
    public function dispatch(string $name, array $args, ?string $uid): array
    {
        $shopId = Authz::currentShopId($uid);

        // The original Postgres functions name their parameters `_x`, `p_x`
        // or plain `x`, and the frontend sends exactly those names. Accept
        // every spelling everywhere so no handler can silently miss one.
        foreach ($args as $key => $value) {
            $base = preg_replace('/^(p_|_)/', '', (string) $key);
            $args[$base] ??= $value;
            $args['_'.$base] ??= $value;
        }

        if (($refused = $this->refuseForeignShop($name, $args, $uid)) !== null) {
            return $refused;
        }

        try {
            $result = match ($name) {
                'list_activity' => app(\App\Services\Activity\ActivityQueryService::class)->list($uid, [
                    'shop_id' => $args['_shop_id'] ?? null, 'user_id' => $args['_user_id'] ?? null,
                    'category' => $args['_category'] ?? null, 'from' => $args['_from'] ?? null, 'to' => $args['_to'] ?? null,
                    'search' => $args['_search'] ?? null, 'limit' => $args['_limit'] ?? 50, 'offset' => $args['_offset'] ?? 0,
                ]),
                'org_sms_available' => ['available' => \App\Services\Org\OrganizationIntegrations::smsGateway() !== null],
                'org_get_integrations' => app(\App\Services\Org\OrganizationIntegrations::class)->get($uid),
                'org_save_integrations' => app(\App\Services\Org\OrganizationIntegrations::class)->save($uid, (array) ($args['_payload'] ?? [])),
                'org_set_shop_sms' => app(\App\Services\Org\OrganizationIntegrations::class)->setShopSms($uid, (string) ($args['_shop'] ?? ''), (bool) ($args['_on'] ?? false)),
                'org_test_sms' => app(\App\Services\Org\OrganizationIntegrations::class)->testSms($uid, (string) ($args['_phone'] ?? '')),
                'org_sms_balance' => app(\App\Services\Org\OrganizationIntegrations::class)->smsBalance($uid),
                'org_test_email' => app(\App\Services\Org\OrganizationIntegrations::class)->testEmail($uid, (string) ($args['_to'] ?? '')),
                'transfer_shops' => app(\App\Services\Inventory\StockTransferService::class)->shops($uid),
                'transfer_available_stock' => app(\App\Services\Inventory\StockTransferService::class)->available($uid, (string) ($args['_from_shop'] ?? ''), $args['_search'] ?? null),
                'send_stock_transfer' => app(\App\Services\Inventory\StockTransferService::class)->send($uid, (array) ($args['_payload'] ?? [])),
                'receive_stock_transfer' => app(\App\Services\Inventory\StockTransferService::class)->receive($uid, (string) ($args['_transfer_id'] ?? '')),
                'cancel_stock_transfer' => app(\App\Services\Inventory\StockTransferService::class)->cancel($uid, (string) ($args['_transfer_id'] ?? ''), $args['_reason'] ?? null),
                'list_stock_transfers' => app(\App\Services\Inventory\StockTransferService::class)->list($uid, $args['_shop'] ?? null, $args['_status'] ?? null),
                'stock_transfer_detail' => app(\App\Services\Inventory\StockTransferService::class)->detail($uid, (string) ($args['_transfer_id'] ?? '')),
                'list_shop_people' => app(\App\Services\Activity\ActivityQueryService::class)->people($uid, (string) ($args['_shop_id'] ?? '')),
                'service_status' => app(\App\Services\Service\ServiceJobService::class)->status($uid),
                'service_technicians' => app(\App\Services\Service\ServiceJobService::class)->technicians($uid),
                'service_list' => app(\App\Services\Service\ServiceJobService::class)->list($uid, (array) ($args['_payload'] ?? [])),
                'service_get' => app(\App\Services\Service\ServiceJobService::class)->get($uid, (string) ($args['_job_id'] ?? '')),
                'service_create' => app(\App\Services\Service\ServiceJobService::class)->create($uid, (array) ($args['_payload'] ?? [])),
                'service_update' => app(\App\Services\Service\ServiceJobService::class)->update($uid, (array) ($args['_payload'] ?? [])),
                'service_set_status' => app(\App\Services\Service\ServiceJobService::class)->setStatus($uid, (array) ($args['_payload'] ?? [])),
                'service_add_note' => app(\App\Services\Service\ServiceJobService::class)->addNote($uid, (array) ($args['_payload'] ?? [])),
                'service_log_call' => app(\App\Services\Service\ServiceJobService::class)->logCall($uid, (array) ($args['_payload'] ?? [])),
                'service_assign' => app(\App\Services\Service\ServiceJobService::class)->assign($uid, (array) ($args['_payload'] ?? [])),
                'service_set_price' => app(\App\Services\Service\ServiceJobService::class)->setPrice($uid, (array) ($args['_payload'] ?? [])),
                'service_search_parts' => app(\App\Services\Service\ServiceJobService::class)->searchParts($uid, (string) ($args['_search'] ?? '')),
                'service_add_part' => app(\App\Services\Service\ServiceJobService::class)->addPart($uid, (array) ($args['_payload'] ?? [])),
                'service_remove_part' => app(\App\Services\Service\ServiceJobService::class)->removePart($uid, (array) ($args['_payload'] ?? [])),
                'service_add_advance' => app(\App\Services\Service\ServiceJobService::class)->addAdvance($uid, (array) ($args['_payload'] ?? [])),
                'service_refund_advance' => app(\App\Services\Service\ServiceJobService::class)->refundAdvance($uid, (array) ($args['_payload'] ?? [])),
                'service_deliver' => app(\App\Services\Service\ServiceJobService::class)->deliver($uid, (array) ($args['_payload'] ?? [])),
                'service_cancel' => app(\App\Services\Service\ServiceJobService::class)->cancel($uid, (array) ($args['_payload'] ?? [])),
                'service_add_photo' => app(\App\Services\Service\ServiceJobService::class)->addPhoto($uid, (array) ($args['_payload'] ?? [])),
                'service_photos' => app(\App\Services\Service\ServiceJobService::class)->photos($uid, (string) ($args['_job_id'] ?? '')),
                'service_remove_photo' => app(\App\Services\Service\ServiceJobService::class)->removePhoto($uid, (array) ($args['_payload'] ?? [])),
                'service_commissions' => app(\App\Services\Service\ServiceJobService::class)->commissions($uid),
                'service_set_commission' => app(\App\Services\Service\ServiceJobService::class)->setCommission($uid, (array) ($args['_payload'] ?? [])),
                'service_add_extra' => app(\App\Services\Service\ServiceJobService::class)->addExtra($uid, (array) ($args['_payload'] ?? [])),
                'service_remove_extra' => app(\App\Services\Service\ServiceJobService::class)->removeExtra($uid, (array) ($args['_payload'] ?? [])),
                'service_extra_names' => app(\App\Services\Service\ServiceJobService::class)->extraNames($uid),
                'service_search_customers' => app(\App\Services\Service\ServiceJobService::class)->searchCustomers($uid, (string) ($args['_search'] ?? '')),
                'service_report' => app(\App\Services\Service\ServiceJobService::class)->report($uid, $args['_from'] ?? null, $args['_to'] ?? null),
                'service_shop_switches' => app(\App\Services\Service\ServiceJobService::class)->shopSwitches($uid),
                'service_set_shop_switch' => app(\App\Services\Service\ServiceJobService::class)->setShopSwitch($uid, (string) ($args['_shop'] ?? ''), (bool) ($args['_on'] ?? false)),
                'warranty_search' => app(\App\Services\Warranty\WarrantyService::class)->search($uid, (string) ($args['_query'] ?? '')),
                'warranty_supplier_for' => app(\App\Services\Warranty\WarrantyService::class)->supplierFor($uid, (string) ($args['_stock_item_id'] ?? '')),
                'warranty_create_claim' => app(\App\Services\Warranty\WarrantyService::class)->create($uid, (array) ($args['_payload'] ?? [])),
                'warranty_advance_claim' => app(\App\Services\Warranty\WarrantyService::class)->advance($uid, (array) ($args['_payload'] ?? [])),
                'org_set_shop_sms_event' => app(\App\Services\Org\OrganizationIntegrations::class)->setShopSmsEvent($uid, (string) ($args['_shop'] ?? ''), (string) ($args['_event'] ?? ''), (bool) ($args['_on'] ?? false)),
                'sms_status' => app(\App\Services\Sms\SmsEvents::class)->status($uid),
                'sms_compose' => app(\App\Services\Sms\SmsEvents::class)->compose($uid, (string) ($args['_kind'] ?? ''), (string) ($args['_id'] ?? '')),
                'sms_send_now' => app(\App\Services\Sms\SmsEvents::class)->sendNow($uid, (string) ($args['_kind'] ?? ''), (string) ($args['_id'] ?? '')),
                'org_save_shop_sms' => app(\App\Services\Org\OrganizationIntegrations::class)->saveShopSms($uid, (string) ($args['_shop'] ?? ''), (array) ($args['_payload'] ?? [])),
                'org_sms_templates' => app(\App\Services\Org\OrganizationIntegrations::class)->templates($uid, (string) ($args['_shop'] ?? '')),
                'org_save_sms_template' => app(\App\Services\Org\OrganizationIntegrations::class)->saveTemplate($uid, (string) ($args['_shop'] ?? ''), (string) ($args['_type'] ?? ''), (string) ($args['_body'] ?? ''), (bool) ($args['_enabled'] ?? true), (bool) ($args['_all_shops'] ?? false)),
                'org_run_sms_reminders' => app(\App\Services\Org\OrganizationIntegrations::class)->runReminders($uid, (string) ($args['_shop'] ?? '')),
                'ensure_sms_defaults' => app(\App\Services\Sms\SmsDefaults::class)->ensure($uid),
                'atomic_batch' => app(AtomicBatchService::class)->run($uid, $args['_ops'] ?? []),
                'complete_pos_sale' => app(CompletePosSaleService::class)->run($uid, $args['_payload'] ?? $args['payload'] ?? $args),
                'cancel_sale' => app(CancelSaleService::class)->run($uid, $args['_sale_id'] ?? $args['sale_id'] ?? $args['p_sale_id'] ?? null),
                'edit_sale_financial' => app(EditSaleFinancialService::class)->run(...$this->editSaleFinancialArgs($uid, $args)),

                'collect_sale_due' => app(CollectSaleDueService::class)->run(
                    $uid,
                    $args['_sale_id'] ?? $args['sale_id'],
                    (float) ($args['_amount'] ?? $args['amount']),
                    $args['_account_id'] ?? $args['account_id'],
                    $args['_note'] ?? $args['note'] ?? null,
                ),
                'collect_customer_bulk_due' => app(CollectCustomerBulkDueService::class)->run(
                    $uid,
                    $args['_customer_id'] ?? $args['customer_id'],
                    (float) ($args['_amount'] ?? $args['amount']),
                    $args['_account_id'] ?? $args['account_id'],
                    $args['_note'] ?? $args['note'] ?? null,
                ),
                'reverse_due_collection' => app(ReverseDueCollectionService::class)->run(
                    $uid,
                    $args['_collection_id'] ?? $args['collection_id'],
                    $args['_reason'] ?? $args['reason'] ?? null,
                ),
                'change_due_collection_account' => app(ChangeDueCollectionAccountService::class)->run(
                    $uid,
                    $args['_collection_id'] ?? $args['collection_id'],
                    $args['_new_account_id'] ?? $args['new_account_id'],
                    $args['_reason'] ?? $args['reason'] ?? null,
                ),
                'change_sale_payment_account' => app(ChangeSalePaymentAccountService::class)->run(
                    $uid,
                    $args['_transaction_id'] ?? $args['transaction_id'],
                    $args['_new_account_id'] ?? $args['new_account_id'],
                    $args['_reason'] ?? $args['reason'] ?? null,
                ),

                'post_cash_transaction' => app(PostCashTransactionService::class)->run($uid, $this->postCashTransactionArgs($args)),
                'void_cash_transaction' => app(VoidCashTransactionService::class)->run(
                    $uid,
                    $args['_transaction_id'] ?? $args['transaction_id'],
                    $args['_reason'] ?? $args['reason'],
                ),

                'post_expense' => app(PostExpenseService::class)->run($uid, $this->postExpenseArgs($args)),
                'update_expense' => app(UpdateExpenseService::class)->run($uid, $args['_expense_id'] ?? $args['expense_id'], $this->postExpenseArgs($args)),
                'void_expense' => app(VoidExpenseService::class)->run(
                    $uid,
                    $args['_expense_id'] ?? $args['expense_id'],
                    $args['_reason'] ?? $args['reason'] ?? null,
                ),

                'inv_adjust_stock' => app(InvAdjustStockService::class)->run($uid, $shopId, $this->unprefixedArgs($args, ['product_id', 'direction', 'reason', 'quantity', 'unit_cost', 'notes'])),
                'inv_set_opening_stock' => app(InvSetOpeningStockService::class)->run($uid, $shopId, $this->unprefixedArgs($args, ['product_id', 'quantity', 'unit_cost', 'opening_date', 'notes'])),
                'mark_item_damaged' => app(MarkItemDamagedService::class)->run($uid, $shopId, $this->unprefixedArgs($args, ['stock_item_id', 'reason', 'estimated_loss', 'scrap_value', 'notes'])),
                'restore_damaged_item' => app(\App\Services\Inventory\RestoreDamagedItemService::class)->run($uid, $shopId, (string) ($args['_stock_item_id'] ?? $args['stock_item_id'] ?? '')),
                // Real Postgres signature is scrap_damaged_item(_id, _stock_item_id,
                // _scrap_value) -- _id is the damaged_items row id, matching what
                // the frontend actually sends (src/hooks/useDamagedItems.ts); the
                // dispatcher previously looked for a nonexistent _damaged_item_id.
                'scrap_damaged_item' => app(ScrapDamagedItemService::class)->run(
                    $uid,
                    $shopId,
                    $args['_id'] ?? $args['_damaged_item_id'] ?? $args['damaged_item_id'] ?? $args['id'],
                    $args['_stock_item_id'] ?? $args['stock_item_id'],
                    isset($args['_scrap_value']) ? (float) $args['_scrap_value'] : (isset($args['scrap_value']) ? (float) $args['scrap_value'] : null),
                ),

                'create_personal_ledger_transaction' => app(CreatePersonalLedgerTransactionService::class)->run($uid, $shopId, $this->personalLedgerArgs($args)),
                'edit_personal_ledger_transaction' => app(EditPersonalLedgerTransactionService::class)->run(
                    $uid, $shopId, $args['p_transaction_id'] ?? $args['_transaction_id'] ?? $args['transaction_id'], $this->personalLedgerArgs($args),
                ),
                'void_personal_ledger_transaction' => app(VoidPersonalLedgerTransactionService::class)->run(
                    $uid,
                    $shopId,
                    $args['_transaction_id'] ?? $args['transaction_id'],
                    $args['_reason'] ?? $args['reason'],
                    $uid,
                ),

                'cancel_purchase' => app(CancelPurchaseService::class)->run($uid, $args['_purchase_id'] ?? $args['purchase_id']),
                'edit_purchase' => app(EditPurchaseService::class)->run(...$this->editPurchaseArgs($uid, $args)),

                'process_return_exchange' => app(ProcessReturnExchangeService::class)->run($uid, $args['_payload'] ?? $args['payload'] ?? $args),
                'void_return_exchange' => app(VoidReturnExchangeService::class)->run(
                    $uid,
                    $args['_return_id'] ?? $args['return_id'],
                    $args['_reason'] ?? $args['reason'],
                ),

                'set_active_shop' => ['shop' => Authz::setActiveShop($uid, $args['_shop'] ?? $args['shop_id'] ?? $args['shop'])],
                'has_role' => Authz::hasRole($uid, $args['_role'] ?? $args['role']),

                'get_customer_balance' => app(\App\Services\Party\CustomerQueryService::class)->balance(
                    $args['_customer_id'] ?? $args['customer_id'],
                ),
                'list_customers_with_balance' => app(\App\Services\Party\CustomerQueryService::class)->list(
                    $uid,
                    $args['_shop_id'] ?? $args['shop_id'],
                    $args['_status'] ?? $args['status'] ?? 'active',
                    $args['_group_id'] ?? $args['group_id'] ?? null,
                    $args['_search'] ?? $args['search'] ?? null,
                    (int) ($args['_limit'] ?? $args['limit'] ?? 25),
                    (int) ($args['_offset'] ?? $args['offset'] ?? 0),
                ),
                'get_supplier_balance' => app(\App\Services\Party\SupplierQueryService::class)->balance(
                    $args['_supplier_id'] ?? $args['supplier_id'],
                ),
                'list_suppliers_with_balance' => app(\App\Services\Party\SupplierQueryService::class)->list(
                    $uid,
                    $args['_shop_id'] ?? $args['shop_id'],
                    $args['_status'] ?? $args['status'] ?? 'active',
                    $args['_category_id'] ?? $args['category_id'] ?? null,
                    $args['_search'] ?? $args['search'] ?? null,
                    (int) ($args['_limit'] ?? $args['limit'] ?? 25),
                    (int) ($args['_offset'] ?? $args['offset'] ?? 0),
                    $args['_sort_by'] ?? $args['sort_by'] ?? 'created_at',
                    $args['_sort_dir'] ?? $args['sort_dir'] ?? 'desc',
                ),
                // The business settings (name, address, phone) were written for the
                // shop that was trading first; other shops print their own.
                'uses_business_settings' => (string) ($args['_shop_id'] ?? '') === (string) \App\Services\Shop\BusinessSettingsShop::id(),
                'get_shop_settings' => app(\App\Services\Shop\ShopSettingsService::class)->get(
                    $uid,
                    $args['_shop_id'] ?? $args['shop_id'],
                ),
                'log_access_denial' => app(\App\Services\Audit\AccessLogService::class)->logAccessDenial(
                    $uid,
                    $args['_operation'] ?? $args['operation'],
                    $args['_resource'] ?? $args['resource'] ?? null,
                    $args['_resource_id'] ?? $args['resource_id'] ?? null,
                    $args['_error_code'] ?? $args['error_code'] ?? null,
                    $args['_reason'] ?? $args['reason'] ?? null,
                    $args['_source'] ?? $args['source'] ?? 'client',
                ),
                'mark_password_changed' => app(\App\Services\Audit\AccessLogService::class)->markPasswordChanged($uid),

                'archive_customer' => app(\App\Services\Admin\ArchiveRestoreService::class)->archiveCustomer($uid, $args['_id'] ?? $args['id']),
                'restore_customer' => app(\App\Services\Admin\ArchiveRestoreService::class)->restoreCustomer($uid, $args['_id'] ?? $args['id']),
                'archive_supplier' => app(\App\Services\Admin\ArchiveRestoreService::class)->archiveSupplier($uid, $args['_id'] ?? $args['id']),
                'restore_supplier' => app(\App\Services\Admin\ArchiveRestoreService::class)->restoreSupplier($uid, $args['_id'] ?? $args['id']),
                'archive_product' => app(\App\Services\Admin\ArchiveRestoreService::class)->archiveProduct($uid, $args['_id'] ?? $args['id']),
                'restore_product' => app(\App\Services\Admin\ArchiveRestoreService::class)->restoreProduct($uid, $args['_id'] ?? $args['id']),

                'list_organization_users' => app(\App\Services\Admin\StaffDirectoryService::class)->listOrganizationUsers($uid),
                'list_shop_role_templates' => app(\App\Services\Admin\StaffDirectoryService::class)->listShopRoleTemplates($uid, $args['_shop_id'] ?? $args['shop_id']),
                'list_shop_staff' => app(\App\Services\Admin\StaffDirectoryService::class)->listShopStaff($uid, $args['_shop_id'] ?? $args['shop_id']),

                'get_purchase_edit_lock_info' => app(\App\Services\Purchasing\PurchaseEditLockInfoService::class)->run($uid, $args['_purchase_id'] ?? $args['purchase_id']),
                'get_sale_items_for_return' => app(\App\Services\Sales\SaleItemsForReturnService::class)->run($args['_sale_id'] ?? $args['sale_id']),

                'pur_list_returns' => app(\App\Services\Purchasing\PurchaseReturnQueryService::class)->listReturns(
                    $uid,
                    $args['_shop_id'] ?? $args['shop_id'],
                    $args['_search'] ?? $args['search'] ?? null,
                    $args['_supplier'] ?? $args['supplier'] ?? null,
                    $args['_from'] ?? $args['from'] ?? null,
                    $args['_to'] ?? $args['to'] ?? null,
                    (int) ($args['_limit'] ?? $args['limit'] ?? 50),
                    (int) ($args['_offset'] ?? $args['offset'] ?? 0),
                ),
                'pur_return_detail' => app(\App\Services\Purchasing\PurchaseReturnQueryService::class)->returnDetail($uid, $args['_return_id'] ?? $args['return_id']),
                'pur_returnable_products' => app(\App\Services\Purchasing\PurchaseReturnQueryService::class)->returnableProducts(
                    $uid,
                    $args['_shop_id'] ?? $args['shop_id'],
                    $args['_supplier_id'] ?? $args['supplier_id'],
                    $args['_search'] ?? $args['search'] ?? null,
                ),
                'pur_purchase_summary' => [app(\App\Services\Purchasing\PurchaseReturnQueryService::class)->purchaseSummary(
                    $uid,
                    $args['_shop_id'] ?? $args['shop_id'],
                    $args['_from'] ?? $args['from'] ?? null,
                    $args['_to'] ?? $args['to'] ?? null,
                )],
                'pur_supplier_purchases' => app(\App\Services\Purchasing\PurchaseReturnQueryService::class)->supplierPurchases($uid, $args['_shop_id'] ?? $args['shop_id']),

                'inv_list_current_stock' => app(\App\Services\Inventory\InventoryStockQueryService::class)->listCurrentStock(
                    $uid,
                    $args['_shop_id'] ?? $args['shop_id'],
                    $args['_search'] ?? $args['search'] ?? null,
                    $args['_category'] ?? $args['category'] ?? null,
                    $args['_brand'] ?? $args['brand'] ?? null,
                    $args['_status'] ?? $args['status'] ?? null,
                    $args['_tracking'] ?? $args['tracking'] ?? null,
                    (int) ($args['_limit'] ?? $args['limit'] ?? 50),
                    (int) ($args['_offset'] ?? $args['offset'] ?? 0),
                ),
                'inv_list_movements' => app(\App\Services\Inventory\InventoryStockQueryService::class)->listMovements(
                    $uid,
                    $args['_shop_id'] ?? $args['shop_id'],
                    $args['_product_id'] ?? $args['product_id'] ?? null,
                    $args['_txn_type'] ?? $args['txn_type'] ?? null,
                    $args['_from'] ?? $args['from'] ?? null,
                    $args['_to'] ?? $args['to'] ?? null,
                    $args['_search'] ?? $args['search'] ?? null,
                    (int) ($args['_limit'] ?? $args['limit'] ?? 50),
                    (int) ($args['_offset'] ?? $args['offset'] ?? 0),
                ),
                'inv_stock_valuation' => [app(\App\Services\Inventory\InventoryStockQueryService::class)->stockValuation($uid, $args['_shop_id'] ?? $args['shop_id'])],

                'get_organization_overview' => app(\App\Services\Admin\OrganizationOverviewService::class)->overview($uid),
                'get_organization_shop_summary' => app(\App\Services\Admin\OrganizationOverviewService::class)->shopSummary(
                    $uid,
                    (int) ($args['p_limit'] ?? 10),
                    (int) ($args['p_offset'] ?? 0),
                ),

                // Super-Admin "open this shop" impersonation flow (src/pages/Shops.tsx,
                // src/pages/shop/ShopImpersonate.tsx, src/components/ShopImpersonationBanner.tsx)
                // — previously entirely unwired. Found/fixed in the 2026-12-22 org/multi-shop audit.
                'create_shop_impersonation' => app(\App\Services\Admin\ShopImpersonationService::class)->create(
                    $uid,
                    $args['p_shop_id'] ?? $args['shop_id'],
                    $args['p_reason'] ?? $args['reason'] ?? null,
                ),
                'consume_shop_impersonation' => app(\App\Services\Admin\ShopImpersonationService::class)->consume(
                    $uid,
                    $args['p_token'] ?? $args['token'] ?? null,
                    $args['p_ip'] ?? $args['ip'] ?? null,
                    $args['p_ua'] ?? $args['ua'] ?? null,
                ),
                'end_shop_impersonation' => app(\App\Services\Admin\ShopImpersonationService::class)->end(
                    $uid,
                    $args['p_session_id'] ?? $args['session_id'],
                ),

                'get_expiry_monitor' => app(\App\Services\Inventory\ExpiryMonitorService::class)->monitor(
                    $uid,
                    $args['_shop_id'] ?? $args['shop_id'],
                    $args['_status'] ?? $args['status'] ?? null,
                    $args['_product_id'] ?? $args['product_id'] ?? null,
                    $args['_supplier_id'] ?? $args['supplier_id'] ?? null,
                    $args['_from'] ?? $args['from'] ?? null,
                    $args['_to'] ?? $args['to'] ?? null,
                    (int) ($args['_limit'] ?? $args['limit'] ?? 50),
                    (int) ($args['_offset'] ?? $args['offset'] ?? 0),
                ),
                'list_undated_expiry_stock' => app(\App\Services\Inventory\ExpiryMonitorService::class)->undated($uid, $args['_shop_id']),
                'set_stock_expiry' => app(\App\Services\Inventory\ExpiryMonitorService::class)->setStockExpiry(
                    $uid, $args['_shop_id'], $args['_product_id'], (int) ($args['_quantity'] ?? 0),
                    $args['_start_date'] ?? null, $args['_expiry_date'] ?? null,
                ),
                'update_batch_expiry' => app(\App\Services\Inventory\ExpiryMonitorService::class)->updateBatchExpiry(
                    $uid, $args['_batch_id'], $args['_start_date'] ?? null, $args['_expiry_date'] ?? null,
                ),
                'get_expiry_monitor_summary' => [app(\App\Services\Inventory\ExpiryMonitorService::class)->summary($uid, $args['_shop_id'] ?? $args['shop_id'])],

                'audit_imei_integrity' => app(\App\Services\Audit\ImeiIntegrityAuditService::class)->audit($uid),
                'get_erp_cash_overview' => app(\App\Services\Reports\DashboardOverviewService::class)->erpCashOverview($uid),
                // Performance-only bundle (not an original Supabase RPC name): see
                // DashboardOverviewService::overviewBundle() doc comment.
                'get_dashboard_overview_bundle' => app(\App\Services\Reports\DashboardOverviewService::class)->overviewBundle($uid),
                // Performance-only bundles (not original Supabase RPC names): see
                // DashboardOverviewService::kpiSalesBundle()/secondaryBundle() doc comments.
                'get_dashboard_kpi_bundle' => app(\App\Services\Reports\DashboardOverviewService::class)->kpiSalesBundle($uid, $args['range'] ?? 'today'),
                'get_dashboard_secondary_bundle' => app(\App\Services\Reports\DashboardOverviewService::class)->secondaryBundle($uid),
                // Performance-only bundle (not an original Supabase RPC name): see
                // ProductFoundationBundleService doc comment. Collapses the three
                // independent useShopCategories/useShopBrands/useUnits reads that
                // every product-catalog screen fires together on mount.
                'get_product_foundation_bundle' => app(\App\Services\Catalog\ProductFoundationBundleService::class)->bundle($uid, $args['_shop_id'] ?? $args['shop_id']),
                // Performance-only bundle (not an original Supabase RPC name): see
                // PersonalLedgerBundleService doc comment. Collapses
                // usePersonalLedgerPeople() + usePersonalLedgerSummary() (which
                // itself re-read personal_ledger_people a second time) into one
                // request.
                'get_personal_ledger_bundle' => app(\App\Services\PersonalLedger\PersonalLedgerBundleService::class)->bundle(),
                'get_erp_financial_summary' => [app(\App\Services\Reports\ErpFinancialSummaryService::class)->summary(
                    $args['_from_date'] ?? $args['from_date'] ?? null,
                    $args['_to_date'] ?? $args['to_date'] ?? null,
                    $args['_account_id'] ?? $args['account_id'] ?? null,
                )],
                'get_executive_dashboard' => app(\App\Services\Admin\ExecutiveDashboardService::class)->run(
                    $uid,
                    $args['p_range'] ?? $args['_range'] ?? $args['range'] ?? null,
                    $args['p_start'] ?? $args['_start'] ?? $args['start'] ?? null,
                    $args['p_end'] ?? $args['_end'] ?? $args['end'] ?? null,
                ),
                // Real Postgres params are _account_id/_date_from/_date_to, but the
                // frontend's one caller (src/pages/AccountLedger.tsx) sends
                // p_account_id/p_from_date/p_to_date -- a pre-existing naming
                // mismatch in the React code itself (predates this port), so accept
                // all three spellings rather than leave the page broken.
                'get_cash_account_reconciliation' => app(\App\Services\Reports\CashAccountReconciliationService::class)->run(
                    $args['p_account_id'] ?? $args['_account_id'] ?? $args['account_id'],
                    $args['p_from_date'] ?? $args['_date_from'] ?? $args['date_from'],
                    $args['p_to_date'] ?? $args['_date_to'] ?? $args['date_to'],
                ),
                'stock_reconciliation_report' => app(\App\Services\Inventory\StockReconciliationReportService::class)->run(
                    $args['p_shop_id'] ?? $args['_shop_id'] ?? $args['shop_id'],
                ),
                'audit_account_reconciliation' => app(\App\Services\Audit\AccountReconciliationAuditService::class)->run($uid),
                'audit_invoice_integrity' => app(\App\Services\Audit\InvoiceIntegrityAuditService::class)->run($uid),
                // Found missing entirely during the 2026-12-21 broader
                // accounting audit (src/pages/SystemHealth.tsx calls both of
                // these, neither was wired -- that admin diagnostics page
                // has been silently broken since the Laravel cutover).
                'audit_ledger_vs_physical' => app(\App\Services\Audit\LedgerVsPhysicalAuditService::class)->run(
                    $uid,
                    $args['_shop_id'] ?? $args['shop_id'],
                ),
                'current_shop_id' => \App\Services\Authz::currentShopId($uid),
                'scan_inventory_drift' => app(\App\Services\Inventory\InventoryDriftScanService::class)->run(
                    $args['p_shop_id'] ?? $args['_shop_id'] ?? $args['shop_id'] ?? null,
                ),
                'unlock_daily_closing' => app(\App\Services\Finance\UnlockDailyClosingService::class)->run(
                    $uid,
                    $args['_id'] ?? $args['id'],
                ),
                // lock_daily_closing(_payload jsonb): PostgREST's single-jsonb-
                // parameter convention means the whole request body IS
                // _payload, so $args here already holds every field the
                // frontend sends (_date, _account_id, _opening_balance, ...) --
                // pass it straight through rather than destructuring it, since
                // LockDailyClosingService reads the same keys the original
                // function reads off _payload.
                'lock_daily_closing' => app(\App\Services\Finance\LockDailyClosingService::class)->run(
                    $uid,
                    $args,
                ),
                'create_installment_plan' => app(\App\Services\Finance\InstallmentService::class)->create($uid, $this->unprefixedArgs($args, ['sale_id', 'count', 'start_date', 'guarantor_name', 'guarantor_phone'])),
                'hard_delete_account' => app(\App\Services\Finance\HardDeleteAccountService::class)->delete(
                    $uid,
                    $args['_account_id'] ?? $args['account_id'],
                ),
                'hard_delete_purchase' => app(\App\Services\Finance\HardDeletePurchaseService::class)->delete(
                    $uid,
                    $args['_purchase_id'] ?? $args['purchase_id'],
                ),
                'hard_delete_stock_item' => app(\App\Services\Finance\HardDeleteStockItemService::class)->delete(
                    $uid,
                    $args['_stock_item_id'] ?? $args['stock_item_id'],
                ),
                'update_account_balance' => app(\App\Services\Finance\UpdateAccountBalanceService::class)->run(
                    $uid,
                    $args['p_account_id'] ?? $args['_account_id'] ?? $args['account_id'],
                    $args['p_delta'] ?? $args['_delta'] ?? $args['delta'],
                ),
                'update_customer_financials' => app(\App\Services\Finance\UpdateCustomerFinancialsService::class)->run(
                    $uid,
                    $args['_id'] ?? $args['id'],
                    $args['_credit_limit'] ?? $args['credit_limit'] ?? null,
                    $args['_opening_balance'] ?? $args['opening_balance'] ?? null,
                ),
                'update_supplier_financials' => app(\App\Services\Finance\UpdateSupplierFinancialsService::class)->run(
                    $uid,
                    $args['_id'] ?? $args['id'],
                    $args['_opening_balance'] ?? $args['opening_balance'] ?? null,
                ),
                'repair_imei_integrity' => app(\App\Services\Audit\RepairImeiIntegrityService::class)->run(
                    $uid,
                    (bool) ($args['_dry_run'] ?? $args['dry_run'] ?? true),
                    $args['_stock_item_ids'] ?? $args['stock_item_ids'] ?? null,
                ),
                'export_stock_movements' => app(\App\Services\Inventory\ExportStockMovementsService::class)->run(
                    $uid,
                    $args['p_shop_id'] ?? $args['_shop_id'] ?? $args['shop_id'],
                    $args['p_from'] ?? $args['_from'] ?? null,
                    $args['p_to'] ?? $args['_to'] ?? null,
                    $args['p_cause'] ?? $args['_cause'] ?? null,
                    isset($args['p_limit']) ? (int) $args['p_limit'] : (isset($args['_limit']) ? (int) $args['_limit'] : null),
                ),
                'update_purchase_metadata' => app(\App\Services\Finance\UpdatePurchaseMetadataService::class)->run(
                    $uid,
                    $args['_purchase_id'] ?? $args['purchase_id'],
                    $args['_reference_no'] ?? $args['reference_no'] ?? null,
                    $args['_notes'] ?? $args['notes'] ?? null,
                ),
                'accounts_fresh_start' => app(\App\Services\Finance\AccountsFreshStartService::class)->run(
                    $uid,
                    $args['_new_openings'] ?? $args['new_openings'] ?? null,
                ),
                'create_first_shop' => app(\App\Services\Admin\CreateFirstShopService::class)->run(
                    $uid,
                    $args['_name'] ?? $args['name'],
                    $args['_code'] ?? $args['code'],
                    $args['_phone'] ?? $args['phone'] ?? null,
                    $args['_email'] ?? $args['email'] ?? null,
                    $args['_address'] ?? $args['address'] ?? null,
                    $args['_currency'] ?? $args['currency'] ?? 'BDT',
                    $args['_timezone'] ?? $args['timezone'] ?? 'Asia/Dhaka',
                )->toArray(),
                'edit_cash_transaction' => app(\App\Services\Finance\EditCashTransactionService::class)->run(
                    $uid,
                    $args['p_transaction_id'] ?? $args['_transaction_id'] ?? $args['transaction_id'],
                    (float) ($args['p_amount'] ?? $args['_amount'] ?? $args['amount']),
                    $args['p_account_id'] ?? $args['_account_id'] ?? $args['account_id'],
                    $args['p_counter_account_id'] ?? $args['_counter_account_id'] ?? $args['counter_account_id'] ?? null,
                    $args['p_date'] ?? $args['_date'] ?? $args['date'] ?? null,
                    $args['p_note'] ?? $args['_note'] ?? $args['note'] ?? null,
                ),
                'create_quick_purchase' => app(\App\Services\Purchasing\CreateQuickPurchaseService::class)->run(
                    $uid,
                    $args['_payload'] ?? $args['payload'] ?? [],
                ),
                'update_quick_purchase' => app(\App\Services\Purchasing\UpdateQuickPurchaseService::class)->run(
                    $uid,
                    $args['_purchase_id'] ?? $args['purchase_id'],
                    $args['_payload'] ?? $args['payload'] ?? [],
                ),
                'pur_post_return' => app(\App\Services\Purchasing\PurPostReturnService::class)->run(
                    $uid,
                    $args['_shop_id'] ?? $args['shop_id'],
                    $args['_supplier_id'] ?? $args['supplier_id'],
                    $args['_grn_id'] ?? $args['grn_id'] ?? null,
                    $args['_reason'] ?? $args['reason'] ?? null,
                    $args['_items'] ?? $args['items'] ?? [],
                ),
                'pur_cancel_return' => app(\App\Services\Purchasing\PurCancelReturnService::class)->run(
                    $uid,
                    $args['_return_id'] ?? $args['return_id'],
                    $args['_reason'] ?? $args['reason'] ?? null,
                ),
                'pur_post_product_return' => app(\App\Services\Purchasing\PurPostProductReturnService::class)->run(
                    $uid,
                    $args['_payload'] ?? $args['payload'] ?? [],
                ),
                'repair_variant_colors_for_product' => app(\App\Services\Inventory\RepairVariantColorsForProductService::class)->run(
                    $uid,
                    $args['_product_id'] ?? $args['product_id'],
                    (bool) ($args['_dry_run'] ?? $args['dry_run'] ?? true),
                ),
                'resolve_drift_alert' => app(\App\Services\Inventory\ResolveDriftAlertService::class)->run(
                    $uid,
                    $args['_alert_id'] ?? $args['alert_id'],
                    $args['_note'] ?? $args['note'] ?? null,
                ),
                'search_imei_diagnostics' => app(\App\Services\Audit\ImeiIntegrityAuditService::class)->searchImei($uid, $args['_imei'] ?? $args['imei'] ?? null),

                'get_account_period_summary' => app(\App\Services\Reports\AccountPeriodSummaryService::class)->run(
                    $uid,
                    $args['_account_id'] ?? $args['account_id'] ?? null,
                    $args['_date_from'] ?? $args['date_from'],
                    $args['_date_to'] ?? $args['date_to'],
                    // New optional arg (not in the original Postgres function --
                    // see AccountPeriodSummaryService's docblock): lets the
                    // frontend's account-type filter narrow the aggregate branch
                    // the same way it narrows the real-time balance tile, so the
                    // two numbers the user compares are always over the same
                    // account set.
                    $args['_account_type'] ?? $args['account_type'] ?? null,
                ),

                'get_monthly_profit_trend' => app(\App\Services\Reports\MonthlyProfitTrendService::class)->run(
                    $args['_shop_id'] ?? $args['shop_id'],
                    $args['_start_date'] ?? $args['start_date'],
                ),

                'list_shop_products' => app(\App\Services\Catalog\ShopProductListService::class)->list(
                    $uid,
                    $args['_shop_id'] ?? $args['shop_id'],
                    $args['_search'] ?? $args['search'] ?? null,
                    $args['_category_id'] ?? $args['category_id'] ?? null,
                    $args['_brand_id'] ?? $args['brand_id'] ?? null,
                    $args['_product_kind'] ?? $args['product_kind'] ?? null,
                    $args['_status'] ?? $args['status'] ?? null,
                    array_key_exists('_has_expiry', $args) ? $args['_has_expiry'] : ($args['has_expiry'] ?? null),
                    (int) ($args['_limit'] ?? $args['limit'] ?? 50),
                    (int) ($args['_offset'] ?? $args['offset'] ?? 0),
                ),

                'get_erp_sales_report' => app(SalesSummaryReportService::class)->run($uid, $this->erpSalesReportArgs($args)),
                'get_sale_items_with_cogs' => app(ProfitSummaryReportService::class)->saleItemsWithCogs(
                    $uid,
                    $args['_shop_id'] ?? $args['shop_id'],
                    $args['_from_date'] ?? $args['from_date'],
                    $args['_to_date'] ?? $args['to_date'],
                ),
                // Real Postgres signature is get_account_opening_balance(_account_id,
                // _date), matching what both frontend callers send
                // (src/hooks/useOpeningBalance.ts, AccountReconciliationReport.tsx);
                // the dispatcher previously looked for a nonexistent _as_of_date.
                'get_account_opening_balance' => app(AccountStatementService::class)->openingBalance(
                    $uid,
                    $args['_account_id'] ?? $args['account_id'],
                    $args['_date'] ?? $args['_as_of_date'] ?? $args['as_of_date'] ?? $args['date'],
                ),
                'get_account_daily_summary' => app(AccountStatementService::class)->dailySummary(
                    $uid,
                    $args['_account_id'] ?? $args['account_id'],
                    $args['_date_from'] ?? $args['date_from'],
                    $args['_date_to'] ?? $args['date_to'],
                ),

                default => throw new NotImplementedRpcException($name),
            };

            // Customer messages for sales, returns and collections. Never fails the action.
            rescue(fn () => app(\App\Services\Sms\SmsEvents::class)->afterRpc($uid, $name, $args, $result));

            return ['data' => $result, 'error' => null];
        } catch (NotImplementedRpcException $e) {
            return ['data' => null, 'error' => ['message' => $e->getMessage(), 'code' => 'NOT_IMPLEMENTED'], 'status' => 501];
        } catch (\Throwable $e) {
            return ['data' => null, 'error' => DbError::from($e), 'status' => 422];
        }
    }

    /**
     * post_cash_transaction's real Postgres parameters are p_kind/p_account_id/
     * p_amount/p_counter_account_id/p_date/p_note, and that is exactly what the
     * frontend sends (src/hooks/useCashTransactions.ts) -- but
     * PostCashTransactionService::run() reads unprefixed keys
     * (kind/account_id/amount/...). Normalize here rather than in the service.
     */
    /**
     * create_personal_ledger_transaction/edit_personal_ledger_transaction's
     * real Postgres parameters are p_person_id/p_transaction_type/p_amount/
     * p_account_id/p_payment_method/p_purpose/p_notes/p_date/p_created_by,
     * and that is exactly what the frontend sends (src/hooks/usePersonalLedger.ts)
     * -- but both services read unprefixed keys.
     */
    protected function personalLedgerArgs(array $args): array
    {
        $g = fn ($k, $def = null) => $args["p_{$k}"] ?? $args["_{$k}"] ?? $args[$k] ?? $def;

        return [
            'person_id' => $g('person_id'),
            'transaction_type' => $g('transaction_type'),
            'amount' => $g('amount'),
            'account_id' => $g('account_id'),
            'payment_method' => $g('payment_method'),
            'purpose' => $g('purpose'),
            'notes' => $g('notes'),
            'date' => $g('date'),
            'created_by' => $g('created_by'),
        ];
    }

    /**
     * General-purpose helper for RPCs whose real Postgres parameters are
     * `_`-prefixed and whose service reads the same keys unprefixed. Used by
     * inv_adjust_stock/inv_set_opening_stock, whose frontend callers
     * (src/hooks/useInventory.ts) send exactly the real pg param names.
     */
    protected function unprefixedArgs(array $args, array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = $args["_{$k}"] ?? $args[$k] ?? null;
        }

        return $out;
    }

    protected function postCashTransactionArgs(array $args): array
    {
        $g = fn ($k, $def = null) => $args["p_{$k}"] ?? $args["_{$k}"] ?? $args[$k] ?? $def;

        return [
            'kind' => $g('kind'),
            'account_id' => $g('account_id'),
            'amount' => $g('amount'),
            'counter_account_id' => $g('counter_account_id'),
            'date' => $g('date'),
            'note' => $g('note'),
        ];
    }

    /**
     * post_expense/update_expense's real Postgres parameters are
     * _category/_amount/_date/_account_id/_note (see src/hooks/useExpenses.ts),
     * but PostExpenseService/UpdateExpenseService read unprefixed keys.
     */
    protected function postExpenseArgs(array $args): array
    {
        $g = fn ($k, $def = null) => $args["_{$k}"] ?? $args[$k] ?? $def;

        return [
            'category' => $g('category'),
            'amount' => $g('amount'),
            'date' => $g('date'),
            'account_id' => $g('account_id'),
            'note' => $g('note'),
        ];
    }

    /**
     * get_erp_sales_report's real Postgres parameters are
     * _shop_id/_from_date/_to_date/_customer_id/_user_id/_category_id/
     * _product_type/_product_id/_payment_status/_invoice_status/_search/
     * _limit/_offset/_sort_col/_sort_dir (see src/pages/Sales.tsx), but
     * SalesSummaryReportService reads unprefixed keys.
     */
    protected function erpSalesReportArgs(array $args): array
    {
        $g = fn ($k, $def = null) => $args["_{$k}"] ?? $args[$k] ?? $def;

        return [
            'shop_id' => $g('shop_id'),
            'from_date' => $g('from_date'),
            'to_date' => $g('to_date'),
            'customer_id' => $g('customer_id'),
            'user_id' => $g('user_id'),
            'category_id' => $g('category_id'),
            'product_type' => $g('product_type', 'all'),
            'product_id' => $g('product_id'),
            'payment_status' => $g('payment_status', 'all'),
            'invoice_status' => $g('invoice_status', 'all'),
            'search' => $g('search'),
            'limit' => $g('limit', 50),
            'offset' => $g('offset', 0),
            'sort_col' => $g('sort_col', 'date'),
            'sort_dir' => $g('sort_dir', 'desc'),
        ];
    }

    protected function editSaleFinancialArgs(?string $uid, array $args): array
    {
        $g = fn ($k, $def = null) => $args["_{$k}"] ?? $args[$k] ?? $def;

        return [
            $uid,
            $g('sale_id'),
            $g('customer_id'),
            (float) $g('discount_amount', 0),
            $g('paid_amount') !== null ? (float) $g('paid_amount') : null,
            $g('sale_type'),
            $g('payment_account_id'),
            $g('notes'),
            $g('edit_reason'),
            $g('subtotal') !== null ? (float) $g('subtotal') : null,
        ];
    }

    protected function editPurchaseArgs(?string $uid, array $args): array
    {
        $g = fn ($k, $def = null) => $args["_{$k}"] ?? $args[$k] ?? $def;

        return [
            $uid,
            $g('purchase_id'),
            $g('invoice_no'),
            $g('date'),
            $g('paid_amount') !== null ? (float) $g('paid_amount') : null,
            $g('notes'),
            $g('memo_url'),
            $g('supplier_id'),
        ];
    }


    /**
     * Server actions that name a shop may only name one the caller belongs to
     * and, when made from inside a shop, only that shop.
     */
    private function refuseForeignShop(string $name, array $args, ?string $uid): ?array
    {
        // These are exactly the actions for moving between shops.
        if (in_array($name, ['set_active_shop', 'create_shop_impersonation'], true)) {
            return null;
        }

        $payload = $args['_payload'] ?? $args['payload'] ?? [];
        $named = array_filter([
            $args['_shop_id'] ?? null,
            is_array($payload) ? ($payload['shop_id'] ?? $payload['_shop_id'] ?? null) : null,
        ], fn ($id) => is_string($id) && $id !== '');

        $current = Authz::requestedShop($uid);

        foreach ($named as $id) {
            $allowed = $current !== null ? $id === $current
                : ($uid && (Authz::isSuperAdmin($uid) || Authz::isShopMember($uid, $id)));

            if (! $allowed) {
                return ['data' => null, 'error' => ['message' => 'You do not have access to this shop.', 'code' => '42501']];
            }
        }

        // Records are named by id. Inside a shop none of them may belong to
        // another one - several services look records up across shops and
        // trust the caller's role.
        if ($current !== null && $this->namesForeignRecord($args, $current)) {
            return ['data' => null, 'error' => ['message' => 'This record belongs to another shop.', 'code' => '42501']];
        }

        return null;
    }

    private const SHOP_RECORD_TABLES = [
        'accounts', 'customers', 'suppliers', 'products', 'stock_items', 'sales', 'sale_items', 'purchases',
        'transactions', 'expenses', 'due_collections', 'returns', 'purchase_returns', 'damaged_items',
        'warranty_claims', 'service_jobs', 'inventory_batches', 'installments', 'installment_payments',
        'personal_ledger_people', 'personal_ledger_transactions', 'daily_closings', 'inventory_drift_alerts',
    ];

    private function namesForeignRecord(array $args, string $shopId): bool
    {
        $ids = [];
        array_walk_recursive($args, function ($value) use (&$ids) {
            if (is_string($value) && \Illuminate\Support\Str::isUuid($value)) {
                $ids[$value] = true;
            }
        });

        if (! $ids) {
            return false;
        }

        foreach (self::SHOP_RECORD_TABLES as $table) {
            if (\Illuminate\Support\Facades\DB::table($table)->whereIn('id', array_keys($ids))->where('shop_id', '!=', $shopId)->exists()) {
                return true;
            }
        }

        return false;
    }
}

class NotImplementedRpcException extends \RuntimeException
{
    public function __construct(string $rpcName)
    {
        parent::__construct("RPC '{$rpcName}' is not yet ported to Laravel. See docs/frontend-rewiring-notes.md for the tracked backlog.");
    }
}
