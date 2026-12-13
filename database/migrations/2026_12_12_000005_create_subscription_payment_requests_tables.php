<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('subscription_payment_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->foreignId('platform_bank_account_id')->constrained('platform_bank_accounts')->restrictOnDelete();

            $table->string('plan_name_snapshot', 150);
            $table->string('billing_period_snapshot', 20);
            $table->unsignedSmallInteger('duration_months_snapshot')->default(1);
            $table->decimal('price_snapshot_lkr', 10, 2);
            $table->json('bank_account_snapshot');

            $table->string('status', 20)->default('pending');
            $table->text('rejection_reason')->nullable();

            $table->foreignId('submitted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('submitted_at');
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'id'], 'sub_pay_req_biz_id_uq');
            $table->index(['business_id', 'status', 'created_at'], 'sub_pay_req_biz_status_idx');
        });

        // Enforce at most ONE pending payment request per business at database level
        DB::statement("
            ALTER TABLE `subscription_payment_requests`
            ADD COLUMN `pending_business_id` BIGINT UNSIGNED
            GENERATED ALWAYS AS (IF(`status` = 'pending', `business_id`, NULL)) PERSISTENT,
            ADD UNIQUE KEY `sub_pay_req_one_pending_uq` (`pending_business_id`)
        ");

        Schema::create('subscription_payment_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('payment_request_id');
            $table->unsignedSmallInteger('version_number')->default(1);
            $table->string('storage_disk', 30)->default('local');
            $table->string('file_path', 500);
            $table->string('original_filename', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size_bytes');
            $table->char('file_sha256', 64);
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['payment_request_id', 'version_number'], 'sub_pay_receipts_req_ver_uq');
            $table->index(['business_id', 'payment_request_id'], 'sub_pay_receipts_biz_req_idx');

            $table->foreign(['business_id', 'payment_request_id'], 'sub_pay_receipts_biz_req_fk')
                ->references(['business_id', 'id'])
                ->on('subscription_payment_requests')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down()
    {
        Schema::dropIfExists('subscription_payment_receipts');
        Schema::dropIfExists('subscription_payment_requests');
    }
};
