<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('trial_histories', 'key_version')) {
            Schema::table('trial_histories', function (Blueprint $table) {
                $table->unsignedSmallInteger('key_version')->default(1)->after('id');
            });
        }

        $dbName = DB::getDatabaseName();
        $indexes = collect(DB::select(
            "SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'trial_histories'",
            [$dbName]
        ))->pluck('INDEX_NAME')->all();

        Schema::table('trial_histories', function (Blueprint $table) use ($indexes) {
            foreach (['trial_histories_email_hash_uq', 'trial_histories_tin_hash_uq', 'trial_histories_reg_no_hash_uq'] as $oldIdx) {
                if (in_array($oldIdx, $indexes, true)) {
                    $table->dropUnique($oldIdx);
                }
            }

            if (!in_array('trial_histories_ver_email_uq', $indexes, true)) {
                $table->unique(['key_version', 'email_hash'], 'trial_histories_ver_email_uq');
            }
            if (!in_array('trial_histories_ver_tin_uq', $indexes, true)) {
                $table->unique(['key_version', 'tin_hash'], 'trial_histories_ver_tin_uq');
            }
            if (!in_array('trial_histories_ver_reg_no_uq', $indexes, true)) {
                $table->unique(['key_version', 'reg_no_hash'], 'trial_histories_ver_reg_no_uq');
            }
        });
    }

    public function down()
    {
        $dbName = DB::getDatabaseName();
        $indexes = collect(DB::select(
            "SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'trial_histories'",
            [$dbName]
        ))->pluck('INDEX_NAME')->all();

        Schema::table('trial_histories', function (Blueprint $table) use ($indexes) {
            foreach (['trial_histories_ver_email_uq', 'trial_histories_ver_tin_uq', 'trial_histories_ver_reg_no_uq'] as $verIdx) {
                if (in_array($verIdx, $indexes, true)) {
                    $table->dropUnique($verIdx);
                }
            }

            if (!in_array('trial_histories_email_hash_uq', $indexes, true)) {
                $table->unique('email_hash', 'trial_histories_email_hash_uq');
            }
            if (!in_array('trial_histories_tin_hash_uq', $indexes, true)) {
                $table->unique('tin_hash', 'trial_histories_tin_hash_uq');
            }
            if (!in_array('trial_histories_reg_no_hash_uq', $indexes, true)) {
                $table->unique('reg_no_hash', 'trial_histories_reg_no_hash_uq');
            }

            if (Schema::hasColumn('trial_histories', 'key_version')) {
                $table->dropColumn('key_version');
            }
        });
    }
};
