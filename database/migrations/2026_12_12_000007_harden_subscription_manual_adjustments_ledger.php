<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // 1. Replace business_id CASCADE FK with RESTRICT so deleting a business cannot cascade-delete adjustment history
        Schema::table('subscription_manual_adjustments', function (Blueprint $table) {
            $table->dropForeign(['business_id']);
            $table->foreign('business_id', 'subscription_manual_adjustments_business_id_foreign')
                ->references('id')
                ->on('businesses')
                ->restrictOnDelete();
        });

        // 2. Add administrator identity snapshot columns so history retains who acted even if the user row is deleted
        Schema::table('subscription_manual_adjustments', function (Blueprint $table) {
            if (!Schema::hasColumn('subscription_manual_adjustments', 'admin_name_snapshot')) {
                $table->string('admin_name_snapshot', 150)->nullable()->after('admin_user_id');
            }
            if (!Schema::hasColumn('subscription_manual_adjustments', 'admin_email_snapshot')) {
                $table->string('admin_email_snapshot', 255)->nullable()->after('admin_name_snapshot');
            }
        });

        // 3. Backfill admin snapshots for any existing rows BEFORE creating the BEFORE UPDATE immutability trigger
        DB::statement("
            UPDATE `subscription_manual_adjustments` sma
            INNER JOIN `users` u ON u.`id` = sma.`admin_user_id`
            SET
                sma.`admin_name_snapshot` = COALESCE(sma.`admin_name_snapshot`, u.`name`),
                sma.`admin_email_snapshot` = COALESCE(sma.`admin_email_snapshot`, u.`email`)
            WHERE sma.`admin_user_id` IS NOT NULL
        ");

        // 4. Add MariaDB 10.4-compatible database-level immutability triggers
        DB::unprepared('DROP TRIGGER IF EXISTS subscription_manual_adjustments_no_update');
        DB::unprepared("
            CREATE TRIGGER subscription_manual_adjustments_no_update
            BEFORE UPDATE ON subscription_manual_adjustments
            FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Manual subscription adjustment records are immutable at database level.';
            END
        ");

        DB::unprepared('DROP TRIGGER IF EXISTS subscription_manual_adjustments_no_delete');
        DB::unprepared("
            CREATE TRIGGER subscription_manual_adjustments_no_delete
            BEFORE DELETE ON subscription_manual_adjustments
            FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Manual subscription adjustment records cannot be deleted at database level.';
            END
        ");
    }

    public function down()
    {
        DB::unprepared('DROP TRIGGER IF EXISTS subscription_manual_adjustments_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS subscription_manual_adjustments_no_update');

        Schema::table('subscription_manual_adjustments', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('subscription_manual_adjustments', 'admin_name_snapshot') ? 'admin_name_snapshot' : null,
                Schema::hasColumn('subscription_manual_adjustments', 'admin_email_snapshot') ? 'admin_email_snapshot' : null,
            ]));

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }

            $table->dropForeign('subscription_manual_adjustments_business_id_foreign');
            $table->foreign('business_id', 'subscription_manual_adjustments_business_id_foreign')
                ->references('id')
                ->on('businesses')
                ->cascadeOnDelete();
        });
    }
};
