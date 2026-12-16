<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_drafts', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("created_by")->nullable();
            $table->text("title")->default("Untitled draft");
            $table->uuid("supplier_id")->nullable();
            $table->text("reference_no")->nullable();
            $table->date("date");
            $table->text("notes")->nullable();
            $table->json("payload")->default("{}");
            $table->text("item_count") /* UNMAPPED pg type: integer(32,0) */->default(0);
            $table->decimal("total_amount", 18, 2)->default(0);
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->index(["shop_id", "updated_at"], "idx_purchase_drafts_shop");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_drafts');
    }
};
