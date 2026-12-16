<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->text("name");
            $table->uuid("category_id")->nullable();
            $table->uuid("brand_id")->nullable();
            $table->text("model")->default("");
            $table->string("sku", 100)->default("");
            $table->string("barcode", 100)->default("");
            $table->enum("product_type", ["mobile", "gadget", "accessory"])->default("accessory");
            $table->enum("track_type", ["quantity", "serial", "imei"])->default("quantity");
            $table->decimal("purchase_price", 18, 2)->default(0);
            $table->decimal("selling_price", 18, 2)->default(0);
            $table->decimal("offer_price", 18, 2)->nullable();
            $table->text("warranty_type")->nullable();
            $table->text("warranty_duration_months") /* UNMAPPED pg type: integer(32,0) */->nullable();
            $table->text("low_stock_limit") /* UNMAPPED pg type: integer(32,0) */->default(5);
            $table->string("status", 30)->default("active");
            $table->text("barcode_mode")->nullable();
            $table->boolean("dual_imei")->default(true);
            $table->text("sim_type")->default("optional");
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->string("product_code", 64)->nullable();
            $table->text("short_name")->nullable();
            $table->text("description")->nullable();
            $table->text("qr_code")->nullable();
            $table->uuid("unit_id")->nullable();
            $table->decimal("cost_price", 18, 2)->default(0);
            $table->decimal("msrp", 18, 2)->nullable();
            $table->decimal("min_selling_price", 18, 2)->default(0);
            $table->text("tax_class")->nullable();
            $table->decimal("vat_rate", 18, 2)->default(0);
            $table->text("tax_mode")->default("none");
            $table->boolean("track_stock")->default(true);
            $table->boolean("allow_negative_stock")->default(false);
            $table->text("reorder_level") /* UNMAPPED pg type: integer(32,0) */->default(0);
            $table->text("tracking_mode")->default("none");
            $table->boolean("warranty_enabled")->default(false);
            $table->text("warranty_duration") /* UNMAPPED pg type: integer(32,0) */->nullable();
            $table->text("warranty_unit")->nullable();
            $table->text("product_kind")->default("stock");
            $table->json("tags") /* was Postgres array */->default("{}");
            $table->timestampTz("updated_at", 0)->useCurrent();
            $table->boolean("has_expiry")->default(false);
            $table->text("expiry_alert_days") /* UNMAPPED pg type: integer(32,0) */->default(30);
            $table->text("supplier_return_window_days") /* UNMAPPED pg type: integer(32,0) */->nullable();
            $table->text("item_code") /* UNMAPPED pg type: bigint(64,0) */;
            $table->boolean("use_manufacturer_barcode")->default(false);
            $table->text("low_stock_threshold") /* UNMAPPED pg type: integer(32,0) */->nullable();

            $table->foreign("brand_id")->references("id")->on("brands")->onDelete("restrict");
            $table->foreign("category_id")->references("id")->on("categories")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->foreign("unit_id")->references("id")->on("units_of_measure")->onDelete("restrict");
            $table->index(["brand_id"], "idx_products_brand");
            $table->index(["category_id"], "idx_products_category");
            $table->index(["shop_id", "created_at"], "idx_products_shop_created");
            $table->index(["shop_id", "status"], "idx_products_shop_status");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
