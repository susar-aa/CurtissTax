<?php

namespace App\Services\Notifications;

use App\Contracts\WhatsAppNotificationAdapter;
use App\Models\SubscriptionNotificationEvent;
use Illuminate\Support\Facades\Log;

/**
 * Placeholder adapter for future official Meta/WhatsApp Cloud API integration.
 * Does not integrate any unofficial WhatsApp service and never blocks subscription operations.
 */
class DeferredOfficialWhatsAppAdapter implements WhatsAppNotificationAdapter
{
    public function send(SubscriptionNotificationEvent $event): array
    {
        Log::info('WhatsApp notification deferred (official API adapter not yet configured).', [
            'notification_event_id' => $event->id,
            'business_id' => $event->business_id,
            'event_type' => $event->event_type,
            'milestone' => $event->milestone,
        ]);

        return [
            'status' => SubscriptionNotificationEvent::STATUS_DEFERRED,
            'error' => 'Official WhatsApp API adapter not configured; delivery deferred.',
        ];
    }
}
