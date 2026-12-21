<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fixes a real, currently-ongoing production bug reported by the client:
 * sale invoices have stopped getting a proper, sequential customer-facing
 * number ("INV-xxx") since go-live.
 *
 * Root cause: the original Postgres schema had a BEFORE INSERT trigger on
 * `sales` (`trg_sales_before_insert` -> `trg_sales_assign_invoice_no()`)
 * that auto-assigned `business_invoice_no` from a single, global sequence
 * (`public.business_invoice_seq`, NOT per-shop) whenever it was NULL:
 *
 *   IF NEW.business_invoice_no IS NULL THEN
 *     n := nextval('public.business_invoice_seq')::text;
 *     NEW.business_invoice_no := 'INV-' || (pad n to at least 3 digits);
 *   END IF;
 *
 * This trigger was never ported to the Laravel app - CompletePosSaleService
 * only ever set the separate `invoice_no` column (the client-generated,
 * temporary "POS-TEMP-xxxxxxxx" placeholder used while a sale is being
 * built), and nothing ever assigned `business_invoice_no` for a sale
 * created after go-live. Confirmed via a live read-only audit: every one
 * of the 36 sales created since the DNS cutover (2026-12-21 14:04:09
 * onward) has NULL business_invoice_no, while the last sale before that
 * timestamp (migrated from the original Supabase data) correctly has one,
 * with no duplicates and no wrong-format values among the ones that do
 * have it (max existing numeric suffix: 3077).
 *
 * This migration:
 *  1. Creates `business_invoice_counters`, a single-row global counter
 *     table (same atomic lock-then-increment pattern already used by
 *     `pur_number_counters` elsewhere in this codebase, just without the
 *     per-shop/kind scoping, since the original sequence was global).
 *  2. Backfills every sale currently missing business_invoice_no, in
 *     creation order (oldest first), so the numbering stays consistent
 *     with when those sales actually happened - exactly the kind of gap
 *     the client flagged ("ইনভয়েসের নাম্বারগুলো আগে যেভাবে শুরু হতো
 *     শেষ হতো এরকমভাবে নাই").
 *  3. Seeds the counter to continue right after the highest number now in
 *     use, so every new sale going forward gets the next sequential
 *     number via BusinessInvoiceNumberService (wired into Sale's model
 *     events by the AssignsBusinessInvoiceNo trait, so it applies no
 *     matter which code path creates a Sale row - the same unconditional
 *     guarantee the original DB trigger gave).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_invoice_counters', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('next_seq');
        });

        DB::transaction(function () {
            $maxRow = DB::selectOne(
                "SELECT MAX(CAST(SUBSTRING(business_invoice_no, 5) AS UNSIGNED)) as max_n FROM sales WHERE business_invoice_no LIKE 'INV-%'"
            );
            $next = ((int) ($maxRow->max_n ?? 0)) + 1;

            $missing = DB::table('sales')
                ->where(fn ($q) => $q->whereNull('business_invoice_no')->orWhere('business_invoice_no', ''))
                ->orderBy('created_at')
                ->orderBy('id')
                ->get(['id']);

            foreach ($missing as $row) {
                $n = (string) $next;
                $formatted = 'INV-'.(strlen($n) < 3 ? str_pad($n, 3, '0', STR_PAD_LEFT) : $n);
                DB::table('sales')->where('id', $row->id)->update(['business_invoice_no' => $formatted]);
                $next++;
            }

            DB::table('business_invoice_counters')->updateOrInsert(['id' => 1], ['next_seq' => $next]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_invoice_counters');
    }
};
