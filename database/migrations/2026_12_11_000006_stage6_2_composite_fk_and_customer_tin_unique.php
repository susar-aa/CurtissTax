<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // 1. Pre-migration safety check: detect any cross-business or orphaned product categories
        $invalidProducts = DB::table('products')
            ->leftJoin('product_categories', 'products.category_id', '=', 'product_categories.id')
            ->whereNotNull('products.category_id')
            ->where(function ($q) {
                $q->whereNull('product_categories.id')
                    ->orWhereColumn('products.business_id', '!=', 'product_categories.business_id');
            })
            ->pluck('products.id')
            ->all();

        if (!empty($invalidProducts)) {
            throw new RuntimeException(
                'Cannot enforce composite category foreign key: products with IDs [' . implode(', ', $invalidProducts) . '] reference missing or cross-business categories. Resolve these records manually first.'
            );
        }

        // 2. Normalize empty-string TINs to NULL, then check for duplicate non-NULL (business_id, tin)
        DB::table('customers')
            ->whereNotNull('tin')
            ->whereRaw("TRIM(tin) = ''")
            ->update(['tin' => null]);

        $duplicateTins = DB::table('customers')
            ->select(['business_id', 'tin', DB::raw('COUNT(*) as cnt')])
            ->whereNotNull('tin')
            ->groupBy('business_id', 'tin')
            ->having('cnt', '>', 1)
            ->get();

        if ($duplicateTins->isNotEmpty()) {
            $pairs = $duplicateTins->map(fn ($r) => "business_id={$r->business_id}, tin={$r->tin}")->implode('; ');
            throw new RuntimeException(
                "Cannot enforce unique customer TIN per business: duplicate TINs found ({$pairs}). Resolve duplicates manually first."
            );
        }

        // 3. Add composite unique key on product_categories (business_id, id)
        Schema::table('product_categories', function (Blueprint $table) {
            $table->unique(['business_id', 'id'], 'prod_cat_biz_id_uq');
        });

        // 4. Replace single-column category FK with composite FK (business_id, category_id) -> (business_id, id)
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->index(['business_id', 'category_id'], 'products_biz_cat_idx');
        });

        DB::statement(
            'ALTER TABLE `products` ADD CONSTRAINT `products_biz_cat_fk` '
            . 'FOREIGN KEY (`business_id`, `category_id`) '
            . 'REFERENCES `product_categories` (`business_id`, `id`) '
            . 'ON DELETE RESTRICT ON UPDATE CASCADE'
        );

        // 5. Enforce unique (business_id, tin) allowing multiple NULLs in MariaDB 10.4
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex('customers_biz_tin_idx');
            $table->unique(['business_id', 'tin'], 'customers_biz_tin_uq');
        });
    }

    public function down()
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique('customers_biz_tin_uq');
            $table->index(['business_id', 'tin'], 'customers_biz_tin_idx');
        });

        DB::statement('ALTER TABLE `products` DROP FOREIGN KEY `products_biz_cat_fk`');

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_biz_cat_idx');
            $table->foreign('category_id')->references('id')->on('product_categories')->nullOnDelete();
        });

        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropUnique('prod_cat_biz_id_uq');
        });
    }
};
