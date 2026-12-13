<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // 1. Replace CASCADE FKs on subscription financial/ledger tables with RESTRICT
        Schema::table('business_subscriptions', function (Blueprint $table) {
            $table->dropForeign('business_subscriptions_business_id_foreign');
            $table->foreign('business_id', 'business_subscriptions_business_id_foreign')
                ->references('id')->on('businesses')->restrictOnDelete();
        });

        Schema::table('subscription_payment_requests', function (Blueprint $table) {
            $table->dropForeign('subscription_payment_requests_business_id_foreign');
            $table->foreign('business_id', 'subscription_payment_requests_business_id_foreign')
                ->references('id')->on('businesses')->restrictOnDelete();
        });

        Schema::table('subscription_payment_receipts', function (Blueprint $table) {
            $table->dropForeign('subscription_payment_receipts_business_id_foreign');
            $table->foreign('business_id', 'subscription_payment_receipts_business_id_foreign')
                ->references('id')->on('businesses')->restrictOnDelete();

            $table->dropForeign('sub_pay_receipts_biz_req_fk');
            $table->foreign(['business_id', 'payment_request_id'], 'sub_pay_receipts_biz_req_fk')
                ->references(['business_id', 'id'])
                ->on('subscription_payment_requests')
                ->restrictOnDelete();
        });

        // 2. Add MariaDB 10.4-compatible immutability triggers on subscription_payment_receipts
        DB::unprepared('DROP TRIGGER IF EXISTS subscription_payment_receipts_no_update');
        DB::unprepared("
            CREATE TRIGGER subscription_payment_receipts_no_update
            BEFORE UPDATE ON subscription_payment_receipts
            FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Subscription payment receipt records are immutable at database level.';
            END
        ");

        DB::unprepared('DROP TRIGGER IF EXISTS subscription_payment_receipts_no_delete');
        DB::unprepared("
            CREATE TRIGGER subscription_payment_receipts_no_delete
            BEFORE DELETE ON subscription_payment_receipts
            FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Subscription payment receipt records cannot be deleted at database level.';
            END
        ");
    }

    public function down()
    {
        DB::unprepared('DROP TRIGGER IF EXISTS subscription_payment_receipts_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS subscription_payment_receipts_no_update');

        Schema::table('subscription_payment_receipts', function (Blueprint $table) {
            $table->dropForeign('sub_pay_receipts_biz_req_fk');
            $table->foreign(['business_id', 'payment_request_id'], 'sub_pay_receipts_biz_req_fk')
                ->references(['business_id', 'id'])
                ->on('subscription_payment_requests')
                ->cascadeOnDelete();

            $table->dropForeign('subscription_payment_receipts_business_id_foreign');
            $table->foreign('business_id', 'subscription_payment_receipts_business_id_foreign')
                ->references('id')->on('businesses')->cascadeOnDelete();
        });

        Schema::table('subscription_payment_requests', function (Blueprint $table) {
            $table->dropForeign('subscription_payment_requests_business_id_foreign');
            $table->foreign('business_id', 'subscription_payment_requests_business_id_foreign')
                ->references('id')->on('businesses')->cascadeOnDelete();
        });

        Schema::table('business_subscriptions', function (Blueprint $table) {
            $table->dropForeign('business_subscriptions_business_id_foreign');
            $table->foreign('business_id', 'business_subscriptions_business_id_foreign')
                ->references('id')->on('businesses')->cascadeOnDelete();
        });
    }
};
