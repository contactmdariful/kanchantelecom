<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliations', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("account_id");
            $table->date("date");
            $table->decimal("system_balance", 18, 2)->default(0);
            $table->decimal("actual_balance", 18, 2)->default(0);
            $table->decimal("difference", 18, 2)->default(0);
            $table->text("adjustment_type")->nullable();
            $table->text("note")->nullable();
            $table->text("status")->default("pending");
            $table->uuid("adjusted_by")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("account_id")->references("id")->on("accounts")->onDelete("cascade");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliations');
    }
};
