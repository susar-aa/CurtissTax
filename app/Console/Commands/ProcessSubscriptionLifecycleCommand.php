<?php

namespace App\Console\Commands;

use App\Services\SubscriptionLifecycleService;
use Illuminate\Console\Command;

class ProcessSubscriptionLifecycleCommand extends Command
{
    protected $signature = 'subscriptions:process-lifecycle {--chunk=100 : Number of subscription records to process per chunk}';

    protected $description = 'Expire due trials and paid subscriptions and generate deduplicated renewal/expiry reminder events.';

    public function handle(SubscriptionLifecycleService $lifecycleService): int
    {
        $chunkSize = max(1, (int) $this->option('chunk'));
        $stats = $lifecycleService->processLifecycle(null, $chunkSize);

        $this->info(sprintf(
            'Lifecycle processed: trials_expired=%d, paid_expired=%d, trial_reminders=%d, paid_reminders=%d',
            $stats['trials_expired'],
            $stats['paid_expired'],
            $stats['trial_reminders_created'],
            $stats['paid_reminders_created']
        ));

        return self::SUCCESS;
    }
}
