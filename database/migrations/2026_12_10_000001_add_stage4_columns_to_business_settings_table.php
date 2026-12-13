<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->string('default_app_locale', 10)->default('en')->after('business_id');
            $table->tinyInteger('financial_year_start_day')->default(1)->after('financial_year_start_month');
            $table->string('date_format', 20)->default('Y-m-d')->after('financial_year_start_day');
            $table->string('timezone', 64)->default('Asia/Colombo')->after('date_format');
            $table->tinyInteger('invoice_number_padding')->default(4)->after('invoice_next_number');
            $table->text('invoice_payment_instructions')->nullable()->after('invoice_footer_notes');
        });
    }

    public function down()
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropColumn([
                'default_app_locale',
                'financial_year_start_day',
                'date_format',
                'timezone',
                'invoice_number_padding',
                'invoice_payment_instructions',
            ]);
        });
    }
};
