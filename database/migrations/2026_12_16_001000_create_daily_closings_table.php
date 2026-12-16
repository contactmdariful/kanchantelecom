<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_closings', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->string("closing_no", 64);
            $table->date("date");
            $table->uuid("account_id");
            $table->decimal("opening_balance", 18, 2)->default(0);
            $table->decimal("inflow", 18, 2)->default(0);
            $table->decimal("outflow", 18, 2)->default(0);
            $table->decimal("closing_balance", 18, 2)->default(0);
            $table->decimal("cash_sales", 18, 2)->default(0);
            $table->decimal("online_sales", 18, 2)->default(0);
            $table->decimal("total_sales", 18, 2)->default(0);
            $table->decimal("total_due_collected", 18, 2)->default(0);
            $table->decimal("total_inst_collected", 18, 2)->default(0);
            $table->decimal("total_expenses", 18, 2)->default(0);
            $table->decimal("total_refunds", 18, 2)->default(0);
            $table->json("payment_breakdown")->default("[]");
            $table->json("account_breakdown")->default("[]");
            $table->timestampTz("locked_at", 0)->useCurrent();
            $table->uuid("locked_by")->nullable();
            $table->text("notes")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("account_id")->references("id")->on("accounts")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->unique(["closing_no", "shop_id"], "daily_closings_shop_id_closing_no_key");
            $table->unique(["account_id", "date", "shop_id"], "daily_closings_shop_id_date_account_id_key");
            $table->unique(["account_id", "date", "shop_id"], "daily_closings_unique_date_account");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_closings');
    }
};
