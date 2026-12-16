<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pur_number_counters', function (Blueprint $table) {
            $table->uuid("shop_id");
            $table->string("kind", 50);
            $table->text("next_seq") /* UNMAPPED pg type: bigint(64,0) */->default(1);
            $table->primary(["kind", "shop_id"]);

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pur_number_counters');
    }
};
