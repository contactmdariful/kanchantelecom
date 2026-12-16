<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table("categories", function (Blueprint $table) {
            $table->foreign("parent_id")->references("id")->on("categories")->onDelete("set null");
        });
        Schema::table("transactions", function (Blueprint $table) {
            $table->foreign("reversal_of")->references("id")->on("transactions")->onDelete("restrict");
        });
    }

    public function down(): void
    {
        Schema::table("categories", function (Blueprint $table) {
            $table->dropForeign(["parent_id"]);
        });
        Schema::table("transactions", function (Blueprint $table) {
            $table->dropForeign(["reversal_of"]);
        });
    }
};
