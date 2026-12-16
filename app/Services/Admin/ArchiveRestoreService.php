<?php

namespace App\Services\Admin;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Authz;

/**
 * Faithful port of six Postgres RPCs: archive_customer, archive_product,
 * archive_supplier, restore_customer, restore_product, restore_supplier.
 * All six return void in the original - each method here returns null
 * on success and throws (via abort()) on failure, matching the
 * established RpcDispatcher convention (see get_shop_settings /
 * ShopSettingsService) where the dispatcher's own catch block turns any
 * thrown HTTP exception into the {data:null, error:{message}} shape.
 *
 * Deliberately preserves an inconsistency present in the originals:
 * customer/supplier allow super_admin OR shop_admin/manager, while
 * product allows ONLY an explicit shop_admin role for that shop - no
 * super_admin bypass at all (the Postgres source for archive_product/
 * restore_product calls has_shop_role() directly with no
 * is_super_admin() OR, unlike every other variant here). This looks
 * like an inconsistency in the original app, not a design choice, but
 * "preserve behavior exactly" means porting it as-is rather than
 * silently harmonizing it.
 */
class ArchiveRestoreService
{
    public function archiveCustomer(?string $callerId, string $id): null
    {
        $customer = Customer::find($id);
        if (! $customer) {
            abort(404, 'Customer not found');
        }
        $this->authorizeCustomerOrSupplier($callerId, $customer->shop_id);
        $customer->update(['status' => 'archived', 'archived_at' => now(), 'archived_by' => $callerId]);

        return null;
    }

    public function restoreCustomer(?string $callerId, string $id): null
    {
        $customer = Customer::find($id);
        if (! $customer) {
            abort(404, 'Customer not found');
        }
        $this->authorizeCustomerOrSupplier($callerId, $customer->shop_id);
        $dupe = Customer::where('shop_id', $customer->shop_id)
            ->where('phone', $customer->phone)
            ->where('status', 'active')
            ->where('id', '!=', $id)
            ->exists();
        if ($dupe) {
            abort(400, 'Another active customer already uses this phone');
        }
        $customer->update(['status' => 'active', 'archived_at' => null, 'archived_by' => null]);

        return null;
    }

    public function archiveSupplier(?string $callerId, string $id): null
    {
        $supplier = Supplier::find($id);
        if (! $supplier) {
            abort(404, 'Supplier not found');
        }
        $this->authorizeCustomerOrSupplier($callerId, $supplier->shop_id);
        $supplier->update(['status' => 'archived', 'archived_at' => now(), 'archived_by' => $callerId]);

        return null;
    }

    public function restoreSupplier(?string $callerId, string $id): null
    {
        $supplier = Supplier::find($id);
        if (! $supplier) {
            abort(404, 'Supplier not found');
        }
        $this->authorizeCustomerOrSupplier($callerId, $supplier->shop_id);
        $dupe = Supplier::where('shop_id', $supplier->shop_id)
            ->where('phone', $supplier->phone)
            ->where('status', 'active')
            ->where('id', '!=', $id)
            ->exists();
        if ($dupe) {
            abort(400, 'Another active supplier already uses this phone');
        }
        $supplier->update(['status' => 'active', 'archived_at' => null, 'archived_by' => null]);

        return null;
    }

    public function archiveProduct(?string $callerId, string $id): null
    {
        $product = Product::find($id);
        if (! $product) {
            abort(404, 'Product not found');
        }
        // No super_admin bypass here - faithful to the original, see
        // class docblock.
        if (! Authz::hasShopRole($callerId, $product->shop_id, ['shop_admin'])) {
            abort(403, 'Not authorized');
        }
        $product->update(['status' => 'archived']);

        return null;
    }

    public function restoreProduct(?string $callerId, string $id): null
    {
        $product = Product::find($id);
        if (! $product) {
            abort(404, 'Product not found');
        }
        if (! Authz::hasShopRole($callerId, $product->shop_id, ['shop_admin'])) {
            abort(403, 'Not authorized');
        }
        $product->update(['status' => 'active']);

        return null;
    }

    private function authorizeCustomerOrSupplier(?string $callerId, ?string $shopId): void
    {
        if (! Authz::isSuperAdmin($callerId) && ! Authz::hasShopRole($callerId, $shopId, ['shop_admin', 'manager'])) {
            abort(403, 'Not authorized');
        }
    }
}
