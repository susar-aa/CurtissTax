<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->onDelete('cascade');
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'name'], 'prod_cat_biz_name_uq');
            $table->index(['business_id', 'is_active'], 'prod_cat_biz_active_idx');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->onDelete('cascade');
            $table->foreignId('category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->string('item_type', 20)->default('product'); // product, service
            $table->string('code', 40);
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('unit_of_measure', 40)->default('pcs');
            $table->decimal('selling_price', 15, 2)->default(0.00);
            $table->string('vat_category', 40); // standard, zero_rated, exempt, out_of_scope
            $table->string('vat_supply_type', 80);
            $table->foreignId('vat_rule_id')->nullable()->constrained('vat_rules')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'code'], 'products_biz_code_uq');
            $table->index(['business_id', 'is_active', 'name'], 'products_biz_active_name_idx');
            $table->index(['business_id', 'item_type'], 'products_biz_type_idx');
            $table->index(['business_id', 'vat_category'], 'products_biz_vat_cat_idx');
        });
    }

    public function down()
    {
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
    }
};
