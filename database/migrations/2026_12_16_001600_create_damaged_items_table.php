<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('damaged_items', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("stock_item_id");
            $table->text("reason");
            $table->decimal("estimated_loss", 18, 2)->default(0);
            $table->decimal("scrap_value", 18, 2)->default(0);
            $table->text("status")->default("damaged");
            $table->date("scrapped_date")->nullable();
            $table->text("notes")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->foreign("stock_item_id")->references("id")->on("stock_items")->onDelete("cascade");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('damaged_items');
    }
};
