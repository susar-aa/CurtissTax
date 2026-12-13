<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // 1. Pre-migration integrity diagnostics (fail loudly, never silently mutate/discard)
        $badCustomers = DB::select("
            SELECT ti.id, ti.business_id, ti.customer_id
            FROM tax_invoices ti
            LEFT JOIN customers c ON c.id = ti.customer_id AND c.business_id = ti.business_id
            WHERE ti.customer_id IS NOT NULL AND c.id IS NULL
        ");
        if (!empty($badCustomers)) {
            $ids = implode(', ', array_map(fn ($r) => $r->id, $badCustomers));
            throw new RuntimeException("Cannot enforce composite customer FK: tax_invoices [{$ids}] reference missing or cross-business customers.");
        }

        $badBranches = DB::select("
            SELECT ti.id, ti.business_id, ti.branch_id
            FROM tax_invoices ti
            LEFT JOIN branches b ON b.id = ti.branch_id AND b.business_id = ti.business_id
            WHERE ti.branch_id IS NOT NULL AND b.id IS NULL
        ");
        if (!empty($badBranches)) {
            $ids = implode(', ', array_map(fn ($r) => $r->id, $badBranches));
            throw new RuntimeException("Cannot enforce composite branch FK: tax_invoices [{$ids}] reference missing or cross-business branches.");
        }

        $badLogs = DB::select("
            SELECT ti.id, ti.business_id, ti.tax_invoice_number_log_id
            FROM tax_invoices ti
            LEFT JOIN tax_invoice_number_logs l ON l.id = ti.tax_invoice_number_log_id AND l.business_id = ti.business_id
            WHERE ti.tax_invoice_number_log_id IS NOT NULL AND l.id IS NULL
        ");
        if (!empty($badLogs)) {
            $ids = implode(', ', array_map(fn ($r) => $r->id, $badLogs));
            throw new RuntimeException("Cannot enforce composite numbering-log FK: tax_invoices [{$ids}] reference missing or cross-business logs.");
        }

        $badItemInvoices = DB::select("
            SELECT it.id, it.business_id, it.tax_invoice_id
            FROM tax_invoice_items it
            LEFT JOIN tax_invoices ti ON ti.id = it.tax_invoice_id AND ti.business_id = it.business_id
            WHERE ti.id IS NULL
        ");
        if (!empty($badItemInvoices)) {
            $ids = implode(', ', array_map(fn ($r) => $r->id, $badItemInvoices));
            throw new RuntimeException("Cannot enforce composite item->invoice FK: tax_invoice_items [{$ids}] have mismatched business_id/tax_invoice_id.");
        }

        $badProducts = DB::select("
            SELECT it.id, it.business_id, it.product_id
            FROM tax_invoice_items it
            LEFT JOIN products p ON p.id = it.product_id AND p.business_id = it.business_id
            WHERE it.product_id IS NOT NULL AND p.id IS NULL
        ");
        if (!empty($badProducts)) {
            $ids = implode(', ', array_map(fn ($r) => $r->id, $badProducts));
            throw new RuntimeException("Cannot enforce composite product FK: tax_invoice_items [{$ids}] reference missing or cross-business products.");
        }

        $badVatRules = DB::select("
            SELECT it.id, it.vat_rule_id
            FROM tax_invoice_items it
            LEFT JOIN vat_rules vr ON vr.id = it.vat_rule_id
            WHERE it.vat_rule_id IS NULL OR vr.id IS NULL
        ");
        if (!empty($badVatRules)) {
            $ids = implode(', ', array_map(fn ($r) => $r->id, $badVatRules));
            throw new RuntimeException("Cannot enforce NOT NULL vat_rule_id FK: tax_invoice_items [{$ids}] have missing or invalid vat_rule_id.");
        }

        $badHistories = DB::select("
            SELECT h.id, h.business_id, h.tax_invoice_id
            FROM tax_invoice_histories h
            LEFT JOIN tax_invoices ti ON ti.id = h.tax_invoice_id AND ti.business_id = h.business_id
            WHERE ti.id IS NULL
        ");
        if (!empty($badHistories)) {
            $ids = implode(', ', array_map(fn ($r) => $r->id, $badHistories));
            throw new RuntimeException("Cannot enforce composite history->invoice FK: tax_invoice_histories [{$ids}] have mismatched business_id/tax_invoice_id.");
        }

        // 2. Add supporting composite unique keys on parent tables
        Schema::table('branches', function (Blueprint $table) {
            $table->unique(['business_id', 'id'], 'branches_biz_id_uq');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->unique(['business_id', 'id'], 'customers_biz_id_uq');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->unique(['business_id', 'id'], 'products_biz_id_uq');
        });
        Schema::table('tax_invoice_number_logs', function (Blueprint $table) {
            $table->unique(['business_id', 'id'], 'tax_inv_num_logs_biz_id_uq');
        });
        Schema::table('tax_invoices', function (Blueprint $table) {
            $table->unique(['business_id', 'id'], 'tax_invoices_biz_id_uq');
        });

        // 3. Replace single-column FKs on tax_invoices with composite tenant-safe FKs
        Schema::table('tax_invoices', function (Blueprint $table) {
            $table->dropForeign(['branch_id']);
            $table->dropForeign(['customer_id']);
            $table->dropForeign(['tax_invoice_number_log_id']);

            $table->index(['business_id', 'branch_id'], 'tax_invoices_biz_branch_idx');
            $table->index(['business_id', 'tax_invoice_number_log_id'], 'tax_invoices_biz_numlog_idx');

            $table->foreign(['business_id', 'branch_id'], 'tax_invoices_biz_branch_fk')
                ->references(['business_id', 'id'])
                ->on('branches')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreign(['business_id', 'customer_id'], 'tax_invoices_biz_customer_fk')
                ->references(['business_id', 'id'])
                ->on('customers')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreign(['business_id', 'tax_invoice_number_log_id'], 'tax_invoices_biz_numlog_fk')
                ->references(['business_id', 'id'])
                ->on('tax_invoice_number_logs')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });

        // 4. Harden tax_invoice_items: integral disclosure columns + composite FKs + NOT NULL vat_rule_id
        Schema::table('tax_invoice_items', function (Blueprint $table) {
            $table->boolean('is_integral_to_taxable_supply')->default(false)->after('eligibility_confirmed');
            $table->string('integral_disclosure_reason', 255)->nullable()->after('is_integral_to_taxable_supply');

            $table->dropForeign(['tax_invoice_id']);
            $table->dropForeign(['product_id']);
            $table->dropForeign(['vat_rule_id']);
        });

        DB::statement('ALTER TABLE `tax_invoice_items` MODIFY `vat_rule_id` BIGINT UNSIGNED NOT NULL');

        Schema::table('tax_invoice_items', function (Blueprint $table) {
            $table->index(['business_id', 'product_id'], 'tax_invoice_items_biz_prod_idx');

            $table->foreign(['business_id', 'tax_invoice_id'], 'tax_invoice_items_biz_inv_fk')
                ->references(['business_id', 'id'])
                ->on('tax_invoices')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();

            $table->foreign(['business_id', 'product_id'], 'tax_invoice_items_biz_prod_fk')
                ->references(['business_id', 'id'])
                ->on('products')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreign('vat_rule_id', 'tax_invoice_items_vat_rule_id_foreign')
                ->references('id')
                ->on('vat_rules')
                ->restrictOnDelete();
        });

        // 5. Harden tax_invoice_histories composite FK
        Schema::table('tax_invoice_histories', function (Blueprint $table) {
            $table->dropForeign(['tax_invoice_id']);

            $table->foreign(['business_id', 'tax_invoice_id'], 'tax_inv_hist_biz_inv_fk')
                ->references(['business_id', 'id'])
                ->on('tax_invoices')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
        });

        // 6. Database-level immutability triggers for issued invoices (covers query-builder/bulk writes)
        DB::unprepared("
            CREATE TRIGGER tax_invoices_no_update_issued
            BEFORE UPDATE ON tax_invoices
            FOR EACH ROW
            BEGIN
                IF OLD.status = 'issued' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Issued tax invoices are immutable at database level.';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER tax_invoices_no_delete_issued
            BEFORE DELETE ON tax_invoices
            FOR EACH ROW
            BEGIN
                IF OLD.status = 'issued' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Issued tax invoices cannot be deleted at database level.';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER tax_invoice_items_no_insert_issued
            BEFORE INSERT ON tax_invoice_items
            FOR EACH ROW
            BEGIN
                IF (SELECT status FROM tax_invoices WHERE id = NEW.tax_invoice_id) = 'issued' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot insert line items into an issued tax invoice.';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER tax_invoice_items_no_update_issued
            BEFORE UPDATE ON tax_invoice_items
            FOR EACH ROW
            BEGIN
                IF (SELECT status FROM tax_invoices WHERE id = OLD.tax_invoice_id) = 'issued' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot update line items of an issued tax invoice.';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER tax_invoice_items_no_delete_issued
            BEFORE DELETE ON tax_invoice_items
            FOR EACH ROW
            BEGIN
                IF (SELECT status FROM tax_invoices WHERE id = OLD.tax_invoice_id) = 'issued' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot delete line items of an issued tax invoice.';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER tax_invoice_histories_no_update
            BEFORE UPDATE ON tax_invoice_histories
            FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tax invoice history records are immutable.';
            END
        ");

        DB::unprepared("
            CREATE TRIGGER tax_invoice_histories_no_delete_issued
            BEFORE DELETE ON tax_invoice_histories
            FOR EACH ROW
            BEGIN
                IF (SELECT status FROM tax_invoices WHERE id = OLD.tax_invoice_id) = 'issued' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot delete history of an issued tax invoice.';
                END IF;
            END
        ");
    }

    public function down()
    {
        DB::unprepared('DROP TRIGGER IF EXISTS tax_invoice_histories_no_delete_issued');
        DB::unprepared('DROP TRIGGER IF EXISTS tax_invoice_histories_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS tax_invoice_items_no_delete_issued');
        DB::unprepared('DROP TRIGGER IF EXISTS tax_invoice_items_no_update_issued');
        DB::unprepared('DROP TRIGGER IF EXISTS tax_invoice_items_no_insert_issued');
        DB::unprepared('DROP TRIGGER IF EXISTS tax_invoices_no_delete_issued');
        DB::unprepared('DROP TRIGGER IF EXISTS tax_invoices_no_update_issued');

        Schema::table('tax_invoice_histories', function (Blueprint $table) {
            $table->dropForeign('tax_inv_hist_biz_inv_fk');
            $table->foreign('tax_invoice_id')->references('id')->on('tax_invoices')->cascadeOnDelete();
        });

        Schema::table('tax_invoice_items', function (Blueprint $table) {
            $table->dropForeign('tax_invoice_items_biz_inv_fk');
            $table->dropForeign('tax_invoice_items_biz_prod_fk');
            $table->dropForeign('tax_invoice_items_vat_rule_id_foreign');
            $table->dropIndex('tax_invoice_items_biz_prod_idx');
            $table->dropColumn(['is_integral_to_taxable_supply', 'integral_disclosure_reason']);
        });

        DB::statement('ALTER TABLE `tax_invoice_items` MODIFY `vat_rule_id` BIGINT UNSIGNED NULL');

        Schema::table('tax_invoice_items', function (Blueprint $table) {
            $table->foreign('tax_invoice_id')->references('id')->on('tax_invoices')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('vat_rule_id')->references('id')->on('vat_rules')->restrictOnDelete();
        });

        Schema::table('tax_invoices', function (Blueprint $table) {
            $table->dropForeign('tax_invoices_biz_branch_fk');
            $table->dropForeign('tax_invoices_biz_customer_fk');
            $table->dropForeign('tax_invoices_biz_numlog_fk');
            $table->dropIndex('tax_invoices_biz_branch_idx');
            $table->dropIndex('tax_invoices_biz_numlog_idx');

            $table->foreign('branch_id')->references('id')->on('branches')->nullOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('tax_invoice_number_log_id')->references('id')->on('tax_invoice_number_logs')->restrictOnDelete();
        });

        Schema::table('tax_invoices', function (Blueprint $table) {
            $table->dropUnique('tax_invoices_biz_id_uq');
        });
        Schema::table('tax_invoice_number_logs', function (Blueprint $table) {
            $table->dropUnique('tax_inv_num_logs_biz_id_uq');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('products_biz_id_uq');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique('customers_biz_id_uq');
        });
        Schema::table('branches', function (Blueprint $table) {
            $table->dropUnique('branches_biz_id_uq');
        });
    }
};
