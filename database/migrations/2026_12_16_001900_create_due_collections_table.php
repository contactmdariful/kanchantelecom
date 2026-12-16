<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('due_collections', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("due_id");
            $table->decimal("amount", 18, 2)->default(0);
            $table->date("date");
            $table->uuid("account_id")->nullable();
            $table->text("note")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->text("resolution_type")->nullable();

            $table->foreign("account_id")->references("id")->on("accounts")->onDelete("restrict");
            $table->foreign("due_id")->references("id")->on("dues")->onDelete("cascade");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->index(["account_id"], "idx_due_collections_account");
            $table->index(["due_id"], "idx_due_collections_due");
            $table->index(["shop_id", "date"], "idx_due_collections_shop_date");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('due_collections');
    }
};
