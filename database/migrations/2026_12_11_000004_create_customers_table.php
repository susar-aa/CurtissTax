<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->onDelete('cascade');
            $table->string('customer_type', 20)->default('business'); // individual, business
            $table->string('customer_code', 40);
            $table->string('name');
            $table->string('contact_person', 150)->nullable();
            $table->string('tin', 50)->nullable();
            $table->boolean('is_vat_registered')->default(false);
            $table->string('vat_number', 50)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('billing_address_line1')->nullable();
            $table->string('billing_address_line2')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('country', 10)->default('LK');
            $table->boolean('has_shipping_address')->default(false);
            $table->string('shipping_address_line1')->nullable();
            $table->string('shipping_address_line2')->nullable();
            $table->string('shipping_city', 100)->nullable();
            $table->string('shipping_district', 100)->nullable();
            $table->string('shipping_country', 10)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'customer_code'], 'customers_biz_code_uq');
            $table->index(['business_id', 'is_active', 'name'], 'customers_biz_active_name_idx');
            $table->index(['business_id', 'customer_type'], 'customers_biz_type_idx');
            $table->index(['business_id', 'tin'], 'customers_biz_tin_idx');
            $table->index(['business_id', 'email'], 'customers_biz_email_idx');
        });
    }

    public function down()
    {
        Schema::dropIfExists('customers');
    }
};
