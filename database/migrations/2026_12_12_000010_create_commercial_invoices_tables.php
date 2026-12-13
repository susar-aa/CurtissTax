<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('commercial_invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();

            $table->string('status', 30)->default('draft'); // draft, issued, cancelled
            $table->string('invoice_number', 40)->nullable();
            $table->string('invoice_locale', 5)->default('en');
            $table->char('currency', 3)->default('LKR');

            $table->date('invoice_date');
            $table->string('payment_terms', 100)->nullable();
            $table->date('due_date')->nullable();

            // Seller (business) snapshot
            $table->string('seller_name', 255);
            $table->string('seller_legal_name', 255)->nullable();
            $table->string('seller_registration_number', 100)->nullable();
            $table->text('seller_address')->nullable();
            $table->string('seller_phone', 40)->nullable();
            $table->string('seller_email', 150)->nullable();
            $table->string('seller_website', 255)->nullable();

            // Customer snapshot
            $table->string('customer_type', 20)->default('business');
            $table->string('customer_name', 255);
            $table->string('customer_code', 60)->nullable();
            $table->string('customer_contact_person', 150)->nullable();
            $table->string('customer_phone', 40)->nullable();
            $table->string('customer_email', 150)->nullable();
            $table->text('customer_billing_address')->nullable();
            $table->text('customer_shipping_address')->nullable();

            // Server-calculated LKR totals (no VAT)
            $table->decimal('subtotal_before_discount', 15, 2)->default(0);
            $table->decimal('line_discount_total', 15, 2)->default(0);
            $table->decimal('invoice_discount_amount', 15, 2)->default(0);
            $table->decimal('discount_total', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2)->default(0);

            // Notes, terms, footer, payment & bank snapshot
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->text('footer_notes')->nullable();
            $table->text('payment_instructions')->nullable();
            $table->boolean('show_bank_details')->default(false);
            $table->json('bank_details_snapshot')->nullable();

            // Issuance, cancellation & audit metadata
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('issued_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'id'], 'comm_invoices_biz_id_uq');
            $table->unique(['business_id', 'invoice_number'], 'comm_invoices_biz_number_uq');
            $table->index(['business_id', 'status', 'invoice_date'], 'comm_invoices_biz_status_date_idx');
            $table->index(['business_id', 'customer_id'], 'comm_invoices_biz_customer_idx');
            $table->index(['business_id', 'grand_total'], 'comm_invoices_biz_grand_total_idx');
            $table->index(['business_id', 'customer_name'], 'comm_invoices_biz_cust_name_idx');

            $table->foreign('business_id', 'comm_invoices_business_fk')
                ->references('id')->on('businesses')->restrictOnDelete();
            $table->foreign(['business_id', 'branch_id'], 'comm_invoices_biz_branch_fk')
                ->references(['business_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['business_id', 'customer_id'], 'comm_invoices_biz_customer_fk')
                ->references(['business_id', 'id'])->on('customers')->restrictOnDelete();
        });

        Schema::create('commercial_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('commercial_invoice_id');
            $table->unsignedSmallInteger('line_number')->default(1);
            $table->unsignedBigInteger('product_id')->nullable();

            $table->string('item_type', 20)->default('product');
            $table->string('item_code', 60)->nullable();
            $table->string('description', 500);
            $table->string('unit_of_measure', 40)->nullable();

            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('line_total', 15, 2);
            $table->timestamps();

            $table->index(['business_id', 'commercial_invoice_id', 'line_number'], 'comm_inv_items_biz_inv_idx');

            $table->foreign('business_id', 'comm_inv_items_business_fk')
                ->references('id')->on('businesses')->restrictOnDelete();
            $table->foreign(['business_id', 'commercial_invoice_id'], 'comm_inv_items_biz_inv_fk')
                ->references(['business_id', 'id'])->on('commercial_invoices')->cascadeOnDelete();
            $table->foreign(['business_id', 'product_id'], 'comm_inv_items_biz_prod_fk')
                ->references(['business_id', 'id'])->on('products')->restrictOnDelete();
        });

        Schema::create('commercial_invoice_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('commercial_invoice_id');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 50);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['business_id', 'commercial_invoice_id', 'created_at'], 'comm_inv_hist_biz_inv_idx');

            $table->foreign('business_id', 'comm_inv_hist_business_fk')
                ->references('id')->on('businesses')->restrictOnDelete();
            $table->foreign(['business_id', 'commercial_invoice_id'], 'comm_inv_hist_biz_inv_fk')
                ->references(['business_id', 'id'])->on('commercial_invoices')->cascadeOnDelete();
        });

        // Database-level immutability triggers (MariaDB 10.4+)
        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoices_no_update_issued');
        DB::unprepared("
            CREATE TRIGGER commercial_invoices_no_update_issued
            BEFORE UPDATE ON commercial_invoices
            FOR EACH ROW
            BEGIN
                IF OLD.status = 'cancelled' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cancelled commercial invoices are immutable at database level.';
                ELSEIF OLD.status = 'issued' THEN
                    IF NOT (
                        NEW.status = 'cancelled'
                        AND NEW.invoice_number <=> OLD.invoice_number
                        AND NEW.grand_total = OLD.grand_total
                        AND NEW.subtotal_before_discount = OLD.subtotal_before_discount
                        AND NEW.discount_total = OLD.discount_total
                        AND NEW.issued_at <=> OLD.issued_at
                        AND NEW.customer_name = OLD.customer_name
                        AND NEW.cancelled_at IS NOT NULL
                        AND NEW.cancellation_reason IS NOT NULL
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Issued commercial invoices are immutable at database level.';
                    END IF;
                END IF;
            END
        ");

        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoices_no_delete_non_draft');
        DB::unprepared("
            CREATE TRIGGER commercial_invoices_no_delete_non_draft
            BEFORE DELETE ON commercial_invoices
            FOR EACH ROW
            BEGIN
                IF OLD.status <> 'draft' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Issued or cancelled commercial invoices cannot be deleted at database level.';
                END IF;
            END
        ");

        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoice_items_no_insert_non_draft');
        DB::unprepared("
            CREATE TRIGGER commercial_invoice_items_no_insert_non_draft
            BEFORE INSERT ON commercial_invoice_items
            FOR EACH ROW
            BEGIN
                IF (SELECT status FROM commercial_invoices WHERE id = NEW.commercial_invoice_id) <> 'draft' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot insert items into a non-draft commercial invoice.';
                END IF;
            END
        ");

        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoice_items_no_update_non_draft');
        DB::unprepared("
            CREATE TRIGGER commercial_invoice_items_no_update_non_draft
            BEFORE UPDATE ON commercial_invoice_items
            FOR EACH ROW
            BEGIN
                IF (SELECT status FROM commercial_invoices WHERE id = OLD.commercial_invoice_id) <> 'draft' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot update items of a non-draft commercial invoice.';
                END IF;
            END
        ");

        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoice_items_no_delete_non_draft');
        DB::unprepared("
            CREATE TRIGGER commercial_invoice_items_no_delete_non_draft
            BEFORE DELETE ON commercial_invoice_items
            FOR EACH ROW
            BEGIN
                IF (SELECT status FROM commercial_invoices WHERE id = OLD.commercial_invoice_id) <> 'draft' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot delete items of a non-draft commercial invoice.';
                END IF;
            END
        ");

        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoice_histories_no_update');
        DB::unprepared("
            CREATE TRIGGER commercial_invoice_histories_no_update
            BEFORE UPDATE ON commercial_invoice_histories
            FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Commercial invoice history records are immutable.';
            END
        ");

        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoice_histories_no_delete');
        DB::unprepared("
            CREATE TRIGGER commercial_invoice_histories_no_delete
            BEFORE DELETE ON commercial_invoice_histories
            FOR EACH ROW
            BEGIN
                IF (SELECT status FROM commercial_invoices WHERE id = OLD.commercial_invoice_id) <> 'draft' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot delete history of a non-draft commercial invoice.';
                END IF;
            END
        ");
    }

    public function down()
    {
        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoice_histories_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoice_histories_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoice_items_no_delete_non_draft');
        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoice_items_no_update_non_draft');
        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoice_items_no_insert_non_draft');
        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoices_no_delete_non_draft');
        DB::unprepared('DROP TRIGGER IF EXISTS commercial_invoices_no_update_issued');

        Schema::dropIfExists('commercial_invoice_histories');
        Schema::dropIfExists('commercial_invoice_items');
        Schema::dropIfExists('commercial_invoices');
    }
};
