<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // Pre-check: ensure no duplicate active/trial rows exist in business_subscriptions
        $dups = DB::select("
            SELECT business_id, COUNT(*) AS cnt
            FROM business_subscriptions
            WHERE status IN ('trial', 'active')
            GROUP BY business_id
            HAVING COUNT(*) > 1
        ");
        if (!empty($dups)) {
            $ids = implode(', ', array_map(fn ($r) => $r->business_id, $dups));
            throw new RuntimeException("Cannot enforce unique active subscription per business: duplicate active/trial rows exist for business_id [{$ids}].");
        }

        // Pre-check: ensure no inconsistent date ranges exist
        $badDates = DB::select("
            SELECT id FROM business_subscriptions
            WHERE ends_at IS NOT NULL AND ends_at < starts_at
        ");
        if (!empty($badDates)) {
            $ids = implode(', ', array_map(fn ($r) => $r->id, $badDates));
            throw new RuntimeException("Cannot enforce date range check: business_subscriptions [{$ids}] have ends_at < starts_at.");
        }

        // 1. Update subscription_plans for Stage 8 (unlimited users/branches/invoices, billing_period, canonical price_lkr)
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->string('billing_period', 20)->default('monthly')->after('slug');
            $table->unsignedSmallInteger('duration_months')->nullable()->after('billing_period');
            $table->unsignedSmallInteger('duration_days')->nullable()->after('duration_months');
            $table->decimal('price_lkr', 10, 2)->default(0.00)->after('price_lkr_annually');
        });

        DB::statement('ALTER TABLE `subscription_plans` MODIFY `max_users` INT NULL');
        DB::statement('ALTER TABLE `subscription_plans` MODIFY `max_invoices_per_month` INT NULL');
        DB::statement('ALTER TABLE `subscription_plans` MODIFY `max_branches` INT NULL');

        // 2. Persistent trial_histories ledger (survives account/business deletion to prevent repeat trials)
        Schema::create('trial_histories', function (Blueprint $table) {
            $table->id();
            $table->char('email_hash', 64);
            $table->string('normalized_email', 255);
            $table->string('business_tin', 30)->nullable();
            $table->string('business_registration_number', 100)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('business_id')->nullable();
            $table->dateTime('trial_started_at');
            $table->dateTime('trial_ends_at');
            $table->timestamp('created_at')->nullable();

            $table->index('email_hash', 'trial_histories_email_hash_idx');
            $table->index('business_tin', 'trial_histories_tin_idx');
            $table->index('business_registration_number', 'trial_histories_reg_no_idx');
            $table->index('user_id', 'trial_histories_user_idx');
            $table->index('business_id', 'trial_histories_business_idx');
        });

        // 3. Harden business_subscriptions ledger
        Schema::table('business_subscriptions', function (Blueprint $table) {
            $table->string('billing_period', 20)->default('monthly')->after('billing_cycle');
            $table->unsignedSmallInteger('duration_months')->nullable()->after('billing_period');
            $table->decimal('price_snapshot', 10, 2)->default(0.00)->after('amount_paid');
            $table->dateTime('approved_at')->nullable()->after('canceled_at');
            $table->foreignId('approved_by_user_id')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->foreignId('previous_subscription_id')->nullable()->after('approved_by_user_id')->constrained('business_subscriptions')->nullOnDelete();
            $table->string('renewal_type', 30)->nullable()->after('previous_subscription_id');

            $table->index(['business_id', 'ends_at'], 'business_subscriptions_biz_ends_idx');
        });

        DB::statement("UPDATE `business_subscriptions` SET `price_snapshot` = `amount_paid` WHERE `price_snapshot` = 0");

        DB::statement("
            ALTER TABLE `business_subscriptions`
            ADD COLUMN `active_business_id` BIGINT UNSIGNED
            GENERATED ALWAYS AS (IF(`status` IN ('trial', 'active'), `business_id`, NULL)) PERSISTENT,
            ADD UNIQUE KEY `business_subscriptions_one_active_uq` (`active_business_id`),
            ADD CONSTRAINT `business_subscriptions_date_range_chk` CHECK (`ends_at` IS NULL OR `ends_at` >= `starts_at`)
        ");
    }

    public function down()
    {
        DB::statement('ALTER TABLE `business_subscriptions` DROP CONSTRAINT `business_subscriptions_date_range_chk`');
        DB::statement('ALTER TABLE `business_subscriptions` DROP INDEX `business_subscriptions_one_active_uq`');
        DB::statement('ALTER TABLE `business_subscriptions` DROP COLUMN `active_business_id`');

        Schema::table('business_subscriptions', function (Blueprint $table) {
            $table->dropIndex('business_subscriptions_biz_ends_idx');
            $table->dropForeign(['approved_by_user_id']);
            $table->dropForeign(['previous_subscription_id']);
            $table->dropColumn([
                'billing_period',
                'duration_months',
                'price_snapshot',
                'approved_at',
                'approved_by_user_id',
                'previous_subscription_id',
                'renewal_type',
            ]);
        });

        Schema::dropIfExists('trial_histories');

        DB::statement('ALTER TABLE `subscription_plans` MODIFY `max_users` INT NOT NULL DEFAULT 1');
        DB::statement('ALTER TABLE `subscription_plans` MODIFY `max_invoices_per_month` INT NOT NULL DEFAULT 50');
        DB::statement('ALTER TABLE `subscription_plans` MODIFY `max_branches` INT NOT NULL DEFAULT 1');

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropColumn(['billing_period', 'duration_months', 'duration_days', 'price_lkr']);
        });
    }
};
