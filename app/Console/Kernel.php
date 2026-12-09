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
        if (!config('seratus.integrations_enabled') || app()->environment('staging', 'testing')) {
            return;
        }
        // $schedule->command('inspire')->hourly();
        $schedule->command('fetch-email:tokped')->everyMinute()->withoutOverlapping(10);
        $schedule->command('fetch-email:shopee')->everyMinute()->withoutOverlapping(10);
        $schedule->command('fetch-email:etsy')->everyMinute()->withoutOverlapping(10);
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
