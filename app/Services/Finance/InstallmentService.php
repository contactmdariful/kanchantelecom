<?php

namespace App\Services\Finance;

use App\Models\Customer;
use App\Models\Installment;
use App\Models\Sale;
use App\Services\Authz;
use App\Services\BdDate;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * An installment plan is a payment schedule over one invoice's due, never a
 * second debt: what is still owed always comes from the invoice itself, so
 * collections, reversals, returns and cancellations keep the plan right.
 */
class InstallmentService
{
    /** Brings every plan of the shop in line with its invoice. */
    public function sync(?string $shopId): void
    {
        if (! $shopId) {
            return;
        }

        $plans = Installment::withoutShopScope()->with(['sale' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('shop_id', $shopId)->get();

        foreach ($plans as $plan) {
            if (! $plan->sale) {
                continue;
            }
            $void = in_array($plan->sale->status, ['cancelled', 'draft'], true);
            $remaining = $void ? 0.0 : max(0.0, min((float) $plan->total_amount, (float) $plan->sale->due_amount));
            $status = $void ? 'cancelled' : ($remaining <= 0 ? 'completed' : 'active');

            if (abs((float) $plan->remaining_amount - $remaining) > 0.001 || $plan->status !== $status) {
                Installment::withoutShopScope()->where('id', $plan->id)
                    ->update(['remaining_amount' => $remaining, 'status' => $status]);
            }
        }
    }

    public function create(?string $uid, array $p): string
    {
        $shopId = Authz::assertActiveShop($uid);

        if (! (Authz::isSuperAdmin($uid) || Authz::isShopMember($uid, $shopId))) {
            throw new AuthorizationException('Not authorized');
        }

        $count = (int) ($p['count'] ?? 0);
        if ($count < 1 || $count > 60) {
            throw new \RuntimeException('Number of installments must be between 1 and 60');
        }

        return DB::transaction(function () use ($shopId, $p, $count) {
            $sale = Sale::where('id', $p['sale_id'] ?? null)->where('shop_id', $shopId)->lockForUpdate()->first();
            if (! $sale || ! in_array($sale->status, ['confirmed', 'partially_returned'], true)) {
                throw new \RuntimeException('Invoice not found or not active');
            }
            $due = (float) $sale->due_amount;
            if ($due <= 0) {
                throw new \RuntimeException('This invoice has no due to split into installments');
            }
            $customer = Customer::where('id', $sale->customer_id)->first();
            if (! $customer || $customer->is_system) {
                throw new \RuntimeException('Installments need a named customer, not Walk-in');
            }

            $this->sync($shopId);
            if (Installment::where('sale_id', $sale->id)->where('status', 'active')->exists()) {
                throw new \RuntimeException('This invoice already has an installment plan');
            }

            $start = Carbon::parse($p['start_date'] ?? BdDate::today())->startOfDay();

            return Installment::create([
                'shop_id' => $shopId,
                'customer_id' => $customer->id,
                'sale_id' => $sale->id,
                'total_amount' => $due,
                'down_payment' => (float) $sale->paid_amount,
                'remaining_amount' => $due,
                'installment_count' => $count,
                'monthly_amount' => ceil($due / $count),
                'start_date' => $start->toDateString(),
                'end_date' => $start->copy()->addMonthsNoOverflow($count)->toDateString(),
                'guarantor_name' => trim((string) ($p['guarantor_name'] ?? '')) ?: null,
                'guarantor_phone' => trim((string) ($p['guarantor_phone'] ?? '')) ?: null,
                'status' => 'active',
            ])->id;
        });
    }
}
