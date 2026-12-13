<?php

namespace App\Console\Commands;

use App\Services\SubscriptionLifecycleService;
use Illuminate\Console\Command;

class DispatchSubscriptionNotificationsCommand extends Command
{
    protected $signature = 'subscriptions:dispatch-notifications {--chunk=100 : Number of notification events to dispatch per chunk}';

    protected $description = 'Dispatch pending and retryable subscription notification events via the configured official adapter.';

    public function handle(SubscriptionLifecycleService $lifecycleService): int
    {
        $chunkSize = max(1, (int) $this->option('chunk'));
        $stats = $lifecycleService->dispatchPendingNotifications(null, $chunkSize);

        $this->info(sprintf(
            'Notifications dispatched: sent=%d, deferred=%d, failed=%d, permanently_failed=%d',
            $stats['sent'],
            $stats['deferred'],
            $stats['failed'],
            $stats['permanently_failed']
        ));

        return self::SUCCESS;
    }
}
