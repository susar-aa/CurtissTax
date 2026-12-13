<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('tax_invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->foreignId('tax_invoice_number_log_id')->nullable()->constrained('tax_invoice_number_logs')->restrictOnDelete();

            $table->string('status', 30)->default('draft');
            $table->string('invoice_number', 40)->nullable();
            $table->string('branch_code', 15)->default('MAIN');
            $table->string('invoice_locale', 5)->default('en');
            $table->char('currency', 3)->default('LKR');

            $table->date('invoice_date');
            $table->date('supply_date');
            $table->string('payment_terms', 100)->nullable();
            $table->date('due_date')->nullable();
            $table->string('pricing_mode', 20)->default('exclusive');

            // Supplier (business) snapshot
            $table->string('supplier_name', 255);
            $table->string('supplier_legal_name', 255)->nullable();
            $table->string('supplier_registration_number', 100)->nullable();
            $table->string('supplier_tin', 30)->nullable();
            $table->string('supplier_vat_number', 50)->nullable();
            $table->text('supplier_address')->nullable();
            $table->string('supplier_phone', 40)->nullable();
            $table->string('supplier_email', 150)->nullable();

            // Customer snapshot
            $table->string('customer_type', 20)->default('business');
            $table->string('customer_name', 255);
            $table->string('customer_code', 60)->nullable();
            $table->string('customer_tin', 30)->nullable();
            $table->boolean('customer_is_vat_registered')->default(false);
            $table->string('customer_vat_number', 50)->nullable();
            $table->string('customer_contact_person', 150)->nullable();
            $table->string('customer_phone', 40)->nullable();
            $table->string('customer_email', 150)->nullable();
            $table->text('customer_billing_address')->nullable();
            $table->text('customer_shipping_address')->nullable();

            // Server-calculated LKR totals
            $table->decimal('subtotal_before_discount', 15, 2)->default(0);
            $table->decimal('discount_total', 15, 2)->default(0);
            $table->decimal('net_total', 15, 2)->default(0);
            $table->decimal('taxable_amount', 15, 2)->default(0);
            $table->decimal('zero_rated_amount', 15, 2)->default(0);
            $table->decimal('exempt_amount', 15, 2)->default(0);
            $table->decimal('out_of_scope_amount', 15, 2)->default(0);
            $table->decimal('vat_total', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2)->default(0);

            // Notes, terms, payment & bank snapshot
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->text('payment_instructions')->nullable();
            $table->boolean('show_bank_details')->default(false);
            $table->json('bank_details_snapshot')->nullable();

            // Issuance & audit metadata
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('issued_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'invoice_number'], 'tax_invoices_biz_number_uq');
            $table->index(['business_id', 'status', 'invoice_date'], 'tax_invoices_biz_status_date_idx');
            $table->index(['business_id', 'supply_date'], 'tax_invoices_biz_supply_date_idx');
            $table->index(['business_id', 'customer_id'], 'tax_invoices_biz_customer_idx');
            $table->index(['business_id', 'grand_total'], 'tax_invoices_biz_grand_total_idx');
            $table->index(['business_id', 'customer_name'], 'tax_invoices_biz_cust_name_idx');
        });

        Schema::create('tax_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('tax_invoice_id')->constrained('tax_invoices')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_number')->default(1);
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();

            $table->string('item_type', 20)->default('product');
            $table->string('item_code', 60)->nullable();
            $table->string('description', 500);
            $table->string('unit_of_measure', 40)->nullable();

            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->boolean('is_vat_inclusive')->default(false);

            // VAT rule & rate snapshot
            $table->foreignId('vat_rule_id')->nullable()->constrained('vat_rules')->restrictOnDelete();
            $table->string('vat_rule_code', 60);
            $table->string('vat_category', 30);
            $table->string('vat_supply_type', 60);
            $table->decimal('vat_rate', 6, 2);
            $table->string('vat_legal_reference', 255);
            $table->boolean('eligibility_confirmed')->default(false);

            $table->decimal('net_amount', 15, 2);
            $table->decimal('vat_amount', 15, 2);
            $table->decimal('gross_amount', 15, 2);
            $table->timestamps();

            $table->index(['business_id', 'tax_invoice_id', 'line_number'], 'tax_invoice_items_biz_inv_idx');
        });

        Schema::create('tax_invoice_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('tax_invoice_id')->constrained('tax_invoices')->cascadeOnDelete();
            $table->string('event', 50);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignId('performed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['business_id', 'tax_invoice_id', 'created_at'], 'tax_inv_hist_biz_inv_idx');
        });
    }

    public function down()
    {
        Schema::dropIfExists('tax_invoice_histories');
        Schema::dropIfExists('tax_invoice_items');
        Schema::dropIfExists('tax_invoices');
    }
};
