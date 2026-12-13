<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->date('vat_registered_at')->nullable()->after('vat_number');
        });

        Schema::create('business_vat_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->onDelete('cascade');
            $table->boolean('is_vat_registered')->default(false);
            $table->string('tin', 50)->nullable();
            $table->string('vat_number', 50)->nullable();
            $table->date('vat_registered_at')->nullable();
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['business_id', 'created_at'], 'biz_vat_history_idx');
        });
    }

    public function down()
    {
        Schema::dropIfExists('business_vat_histories');

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('vat_registered_at');
        });
    }
};
