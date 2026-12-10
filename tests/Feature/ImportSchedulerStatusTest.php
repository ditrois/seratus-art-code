<?php

namespace Tests\Feature;

use App\Console\Scheduling\ImportScheduleRunCommand;
use App\Models\GlobalData;
use App\Services\InboundMailbox;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\EventMutex;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class ImportSchedulerStatusTest extends TestCase
{
    use RefreshDatabase;

    private function scheduled(string $market, int|\Throwable $result): Event
    {
        return new class(\Mockery::mock(EventMutex::class), 'php artisan fetch-email:'.$market, $result) extends Event
        {
            public function __construct(EventMutex $mutex, string $command, private int|\Throwable $result)
            {
                parent::__construct($mutex, $command, null);
            }

            protected function execute($container)
            {
                if ($this->result instanceof \Throwable) {
                    throw $this->result;
                }

                return $this->result;
            }
        };
    }

    private function due(array $events): void
    {
        $schedule = \Mockery::mock(Schedule::class);
        $schedule->shouldReceive('dueEvents')->andReturn(new Collection($events));
        $this->app->instance(Schedule::class, $schedule);
        // Do not send synthetic exceptions to external reporting integrations.
        $handler = \Mockery::mock(ExceptionHandler::class);
        $handler->shouldReceive('report');
        $this->app->instance(ExceptionHandler::class, $handler);
    }

    public function test_real_artisan_registration_uses_failure_aware_scheduler(): void
    {
        $this->assertInstanceOf(ImportScheduleRunCommand::class, Artisan::all()['schedule:run']);
    }

    public function test_failed_import_prints_fai_l_exits_nonzero_and_continues_other_markets(): void
    {
        Events::fake([ScheduledTaskFailed::class, ScheduledTaskFinished::class]);
        Log::shouldReceive('error')->once()->with('Seratus scheduled import failed.', ['market' => 'tokped', 'exit_code' => 1]);
        $this->due([$this->scheduled('tokped', 1), $this->scheduled('shopee', 0), $this->scheduled('etsy', 0)]);

        $this->assertSame(1, Artisan::call('schedule:run'));
        $output = Artisan::output();
        $lines = array_values(array_filter(explode("\n", $output), fn ($line) => str_contains($line, 'Running [')));
        $this->assertCount(3, $lines);
        $this->assertStringContainsString('FAIL', $lines[0]);
        $this->assertStringNotContainsString('DONE', $lines[0]);
        $this->assertStringContainsString('DONE', $lines[1]);
        $this->assertStringContainsString('DONE', $lines[2]);
        Events::assertDispatchedTimes(ScheduledTaskFailed::class, 1);
        Events::assertDispatchedTimes(ScheduledTaskFinished::class, 3);
    }

    public function test_all_successful_imports_print_don_e_and_exit_zero(): void
    {
        Log::shouldReceive('error')->never();
        $this->due([$this->scheduled('tokped', 0), $this->scheduled('shopee', 0), $this->scheduled('etsy', 0)]);
        $this->assertSame(0, Artisan::call('schedule:run'));
        $this->assertSame(3, substr_count(Artisan::output(), 'DONE'));
        $this->assertStringNotContainsString('FAIL', Artisan::output());
    }

    public function test_exception_before_exit_code_is_failure_not_null_equals_zero_success(): void
    {
        Log::shouldReceive('error')->once()->with('Seratus scheduled import failed.', ['market' => 'tokped', 'exit_code' => null]);
        $this->due([$this->scheduled('tokped', new \RuntimeException('Synthetic private error'))]);
        $this->assertSame(1, Artisan::call('schedule:run'));
        $this->assertStringContainsString('FAIL', Artisan::output());
        $this->assertStringNotContainsString('DONE', Artisan::output());
        $this->assertStringNotContainsString('Synthetic private error', Artisan::output());
    }

    public function test_overlap_is_skippe_d_not_success_or_failure_and_mutex_is_retained(): void
    {
        Log::shouldReceive('error')->never();
        $mutex = \Mockery::mock(EventMutex::class);
        $event = new Event($mutex, 'php artisan fetch-email:etsy', null);
        $event->withoutOverlapping(10);
        $mutex->shouldReceive('exists')->once()->with($event)->andReturn(false);
        $mutex->shouldReceive('create')->once()->with($event)->andReturn(false);
        $mutex->shouldNotReceive('forget');
        $this->due([$event]);
        $this->assertSame(0, Artisan::call('schedule:run'));
        $this->assertStringContainsString('SKIPPED', Artisan::output());
        $this->assertStringNotContainsString('DONE', Artisan::output());
    }

    public function test_no_due_tasks_is_success_without_running_integrations(): void
    {
        $this->due([]);
        $this->assertSame(0, Artisan::call('schedule:run'));
        $this->assertStringContainsString('No scheduled commands', Artisan::output());
    }

    public function test_failed_diagnostic_logging_cannot_mask_tick_failure(): void
    {
        Log::shouldReceive('error')->once()->andThrow(new \RuntimeException('Synthetic logging failure'));
        $this->due([$this->scheduled('tokped', 2)]);
        $this->assertSame(1, Artisan::call('schedule:run'));
        $this->assertStringContainsString('FAIL', Artisan::output());
    }

    public static function markets(): array
    {
        return [['tokped'], ['shopee'], ['etsy']];
    }

    #[DataProvider('markets')]
    public function test_real_import_command_failure_keeps_cursor_and_does_not_retry(string $market): void
    {
        GlobalData::create(['key' => 'last_'.$market.'_email_fetch', 'value' => '01-Dec-2026']);
        $mailbox = \Mockery::mock(InboundMailbox::class);
        $mailbox->shouldReceive('searchMailbox')->once()->andThrow(new \RuntimeException('Synthetic private connection failure'));
        $mailbox->shouldNotReceive('getMail');
        $this->app->instance(InboundMailbox::class, $mailbox);
        Log::shouldReceive('error')->once()->with('Seratus scheduled import failed.', ['market' => $market, 'exit_code' => null]);
        $event = new class(\Mockery::mock(EventMutex::class), 'php artisan fetch-email:'.$market, null) extends Event
        {
            protected function execute($container)
            {
                preg_match('/fetch-email:(tokped|shopee|etsy)/', $this->command, $matches);

                return Artisan::call($matches[0]);
            }
        };
        $this->due([$event]);

        $output = new BufferedOutput;
        $this->assertSame(1, Artisan::call('schedule:run', [], $output));
        $text = $output->fetch();
        $this->assertStringContainsString('FAIL', $text);
        $this->assertStringNotContainsString('DONE', $text);
        $this->assertDatabaseHas('global_data', ['key' => 'last_'.$market.'_email_fetch', 'value' => '01-Dec-2026']);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_a_later_tick_does_not_inherit_the_previous_tick_failure(): void
    {
        Log::shouldReceive('error')->once();
        $failed = $this->scheduled('tokped', 1);
        $succeeded = $this->scheduled('tokped', 0);
        $schedule = \Mockery::mock(Schedule::class);
        $schedule->shouldReceive('dueEvents')->twice()->andReturn(new Collection([$failed]), new Collection([$succeeded]));
        $this->due([]);
        $this->app->instance(Schedule::class, $schedule);

        $this->assertSame(1, Artisan::call('schedule:run'));
        $this->assertSame(0, Artisan::call('schedule:run'));
        $this->assertStringContainsString('DONE', Artisan::output());
        $this->assertStringNotContainsString('FAIL', Artisan::output());
    }
}
