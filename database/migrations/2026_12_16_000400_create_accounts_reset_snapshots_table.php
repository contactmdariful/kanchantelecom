<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts_reset_snapshots', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("performed_by")->nullable();
            $table->timestampTz("performed_at", 0)->useCurrent();
            $table->json("accounts_before")->default("[]");
            $table->json("transactions_removed")->default("[]");
            $table->json("reconciliations_removed")->default("[]");
            $table->json("new_openings")->default("{}");
            $table->text("manual_count") /* UNMAPPED pg type: integer(32,0) */->default(0);
            $table->text("recon_count") /* UNMAPPED pg type: integer(32,0) */->default(0);
            $table->text("notes")->nullable();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts_reset_snapshots');
    }
};
