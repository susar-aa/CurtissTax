<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('vat_rules', function (Blueprint $table) {
            $table->text('qualifying_conditions')->nullable()->after('description');
            $table->boolean('requires_evidence')->default(false)->after('qualifying_conditions');
            $table->string('evidence_type', 255)->nullable()->after('requires_evidence');
        });

        Schema::table('business_vat_histories', function (Blueprint $table) {
            $table->date('effective_from')->nullable()->after('vat_registered_at');
            $table->date('effective_to')->nullable()->after('effective_from');
            $table->index(['business_id', 'effective_from', 'effective_to'], 'biz_vat_hist_dates_idx');
        });

        Schema::table('tax_invoice_sequences', function (Blueprint $table) {
            $table->string('delimiter', 1)->default('_')->after('branch_code');
        });

        // Restrict deletion of sequences that have issued tax invoice number logs
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `tax_invoice_number_logs` DROP FOREIGN KEY `tax_invoice_number_logs_sequence_id_foreign`');
            DB::statement('ALTER TABLE `tax_invoice_number_logs` ADD CONSTRAINT `tax_invoice_number_logs_sequence_id_foreign` FOREIGN KEY (`sequence_id`) REFERENCES `tax_invoice_sequences` (`id`) ON DELETE RESTRICT');
        }
    }

    public function down()
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `tax_invoice_number_logs` DROP FOREIGN KEY `tax_invoice_number_logs_sequence_id_foreign`');
            DB::statement('ALTER TABLE `tax_invoice_number_logs` ADD CONSTRAINT `tax_invoice_number_logs_sequence_id_foreign` FOREIGN KEY (`sequence_id`) REFERENCES `tax_invoice_sequences` (`id`) ON DELETE CASCADE');
        }

        Schema::table('tax_invoice_sequences', function (Blueprint $table) {
            $table->dropColumn('delimiter');
        });

        Schema::table('business_vat_histories', function (Blueprint $table) {
            $table->dropIndex('biz_vat_hist_dates_idx');
            $table->dropColumn(['effective_from', 'effective_to']);
        });

        Schema::table('vat_rules', function (Blueprint $table) {
            $table->dropColumn(['qualifying_conditions', 'requires_evidence', 'evidence_type']);
        });
    }
};
