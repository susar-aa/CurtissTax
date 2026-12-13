<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('subscription_notification_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('business_subscription_id');
            $table->foreign('business_id', 'sub_notif_evt_biz_fk')
                ->references('id')->on('businesses')->restrictOnDelete();
            $table->foreign('business_subscription_id', 'sub_notif_evt_sub_fk')
                ->references('id')->on('business_subscriptions')->restrictOnDelete();
            $table->string('event_type', 50);
            $table->string('milestone', 30);
            $table->string('channel', 30)->default('whatsapp');
            $table->string('recipient', 100)->nullable();
            $table->json('payload');
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('max_attempts')->default(3);
            $table->text('last_error')->nullable();
            $table->dateTime('next_retry_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['business_id', 'business_subscription_id', 'event_type', 'milestone'],
                'sub_notif_evt_dedupe_uq'
            );
            $table->index(['status', 'next_retry_at'], 'sub_notif_evt_dispatch_idx');
            $table->index(['business_id', 'created_at'], 'sub_notif_evt_biz_created_idx');
        });
    }

    public function down()
    {
        Schema::dropIfExists('subscription_notification_events');
    }
};
