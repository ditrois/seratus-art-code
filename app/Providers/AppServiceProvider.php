<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Http;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Extend also works when Laravel's console provider is loaded lazily.
        $this->app->extend(\Illuminate\Console\Scheduling\ScheduleRunCommand::class,
            fn () => new \App\Console\Scheduling\ImportScheduleRunCommand);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        if ($this->app->environment('staging', 'testing')) {
            config(['seratus.integrations_enabled' => false, 'mail.default' => 'array', 'inertia.ssr.enabled' => false]);
            Http::preventStrayRequests();
        }
    }
}
