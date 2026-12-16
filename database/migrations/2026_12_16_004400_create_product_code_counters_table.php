<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_code_counters', function (Blueprint $table) {
            $table->uuid("shop_id")->primary();
            $table->text("next_value") /* UNMAPPED pg type: bigint(64,0) */->default(1);

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_code_counters');
    }
};
