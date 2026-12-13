<?php

namespace App\Contracts;

use App\Models\SubscriptionNotificationEvent;

interface WhatsAppNotificationAdapter
{
    /**
     * Dispatch a subscription lifecycle notification via an official WhatsApp API provider.
     *
     * Must return an associative array:
     *   ['status' => 'sent'|'deferred'|'failed', 'error' => ?string]
     */
    public function send(SubscriptionNotificationEvent $event): array;
}
