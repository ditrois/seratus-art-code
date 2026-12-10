<?php

namespace App\Console\Scheduling;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Console\Scheduling\ScheduleRunCommand;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Log;

/** Keep Laravel's scheduling/locking, but propagate Seratus import failures. */
class ImportScheduleRunCommand extends ScheduleRunCommand
{
    private bool $importFailed = false;

    public function handle(Schedule $schedule, Dispatcher $dispatcher, Cache $cache, ExceptionHandler $handler)
    {
        $this->importFailed = false;
        parent::handle($schedule, $dispatcher, $cache, $handler);

        return $this->importFailed ? self::FAILURE : self::SUCCESS;
    }

    protected function runEvent($event)
    {
        if ($event->runInBackground || ! preg_match('/\bfetch-email:(tokped|shopee|etsy)\b/', $event->command ?? '', $matches)) {
            return parent::runEvent($event);
        }

        $original = $this->components;
        $this->components = new ImportTaskOutput($this->output, $event, function () use ($event, $matches) {
            $this->importFailed = true;
            // Do not expose mailbox credentials, message bodies or exceptions.
            try {
                Log::error('Seratus scheduled import failed.', [
                    'market' => $matches[1],
                    'exit_code' => $event->exitCode,
                ]);
            } catch (\Throwable) {
                // Failure to write diagnostics must never turn the tick green.
            }
        });

        try {
            // Retain framework events, callbacks, mutex release and reporting.
            parent::runEvent($event);
        } finally {
            $this->components = $original;
        }
    }
}
