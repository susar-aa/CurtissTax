<?php

namespace App\Providers;

use App\Contracts\WhatsAppNotificationAdapter;
use App\Services\Notifications\DeferredOfficialWhatsAppAdapter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->bind(WhatsAppNotificationAdapter::class, DeferredOfficialWhatsAppAdapter::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        //
    }
}
