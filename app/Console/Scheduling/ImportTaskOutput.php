<?php

namespace App\Console\Scheduling;

use Closure;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\View\Components\Factory;
use Illuminate\Console\View\TaskResult;

/** Normalize the scheduler's boolean callback for Laravel's integer renderer. */
class ImportTaskOutput extends Factory
{
    public function __construct($output, private Event $event, private Closure $failed)
    {
        parent::__construct($output);
    }

    public function __call($method, $parameters)
    {
        if ($method === 'task') {
            $task = $parameters[1];
            $parameters[1] = function () use ($task) {
                try {
                    $task();
                } catch (\Throwable $error) {
                    ($this->failed)();
                    throw $error;
                }

                if ($this->event->skippedBecauseOverlapping) {
                    return TaskResult::Skipped->value;
                }
                if ($this->event->exitCode === 0) {
                    return TaskResult::Success->value;
                }

                ($this->failed)();

                return TaskResult::Failure->value;
            };
        }

        return parent::__call($method, $parameters);
    }
}
