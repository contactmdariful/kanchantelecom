<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_purchase_balances', function (Blueprint $table) {
            $table->uuid("shop_id");
            $table->uuid("supplier_id");
            $table->text("purchase_total") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("paid_amount") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("outstanding_amount") /* UNMAPPED pg type: numeric(16,2) */->nullable();
            $table->timestampTz("updated_at", 0)->useCurrent();
            $table->primary(["shop_id", "supplier_id"]);

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->foreign("supplier_id")->references("id")->on("suppliers")->onDelete("cascade");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_purchase_balances');
    }
};
