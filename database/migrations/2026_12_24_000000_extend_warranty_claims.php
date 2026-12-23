<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive only: the claim workflow's extra fields. Existing rows are untouched. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warranty_claims', function (Blueprint $t) {
            $t->uuid('stock_item_id')->nullable()->change();
            $t->string('claim_no', 20)->nullable();
            $t->uuid('sale_id')->nullable()->index();
            $t->uuid('sale_item_id')->nullable()->index();
            $t->uuid('product_id')->nullable();
            $t->string('customer_name')->nullable();
            $t->string('customer_phone', 40)->nullable();
            $t->text('condition_note')->nullable();
            $t->text('accessories')->nullable();
            $t->date('promised_date')->nullable();
            $t->uuid('supplier_id')->nullable();
            $t->date('sent_date')->nullable();
            $t->string('company_reference')->nullable();
            $t->date('expected_date')->nullable();
            $t->string('outcome', 20)->nullable();
            $t->string('replacement_note')->nullable();
            $t->uuid('replacement_stock_item_id')->nullable();
            $t->decimal('company_charge', 18, 2)->default(0);
            $t->decimal('customer_charge', 18, 2)->default(0);
            $t->date('delivered_date')->nullable();
            $t->json('history')->nullable();
        });
    }

    public function down(): void
    {
        // Claim data is kept.
    }
};
