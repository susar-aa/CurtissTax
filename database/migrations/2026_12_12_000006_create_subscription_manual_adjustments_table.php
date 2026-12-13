<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('subscription_manual_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('admin_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->foreignId('business_subscription_id')->constrained('business_subscriptions')->restrictOnDelete();
            $table->string('action_type', 40);
            $table->text('reason');
            $table->json('previous_state')->nullable();
            $table->json('new_state');
            $table->dateTime('performed_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['business_id', 'performed_at'], 'sub_man_adj_biz_perf_idx');
        });
    }

    public function down()
    {
        Schema::dropIfExists('subscription_manual_adjustments');
    }
};
