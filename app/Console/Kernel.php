<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Shared-hosting friendly schedule (single cron: * * * * * php artisan schedule:run)
        // Uses default file/database lock without Redis, Supervisor, or persistent workers.
        $schedule->command('subscriptions:process-lifecycle --chunk=100')
            ->hourly()
            ->withoutOverlapping();

        $schedule->command('subscriptions:dispatch-notifications --chunk=100')
            ->everyFifteenMinutes()
            ->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
