<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('platform_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('bank_name', 150);
            $table->string('account_holder_name', 150);
            $table->string('account_number', 60);
            $table->string('branch_name', 150);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['bank_name', 'account_number'], 'platform_bank_accounts_bank_acc_uq');
            $table->index(['is_active', 'bank_name'], 'platform_bank_accounts_active_idx');
        });
    }

    public function down()
    {
        Schema::dropIfExists('platform_bank_accounts');
    }
};
