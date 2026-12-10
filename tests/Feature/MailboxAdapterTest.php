<?php

namespace Tests\Feature;

use App\Services\InboundMailbox;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Webklex\PHPIMAP\Attribute;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Config;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\IMAP;
use Webklex\PHPIMAP\Message;
use Webklex\PHPIMAP\Query\WhereQuery;

class MailboxAdapterTest extends TestCase
{
    private function adapter(WhereQuery $query): InboundMailbox
    {
        return new class($query) extends InboundMailbox
        {
            public function __construct(private WhereQuery $offlineQuery) {}

            protected function query(): WhereQuery
            {
                return $this->offlineQuery;
            }
        };
    }

    public function test_search_preserves_repeated_subject_criteria_and_uid_values(): void
    {
        $query = \Mockery::mock(WhereQuery::class);
        $query->shouldReceive('where')->with('SINCE', '01-Dec-2026')->once()->andReturnSelf();
        $query->shouldReceive('where')->with('SUBJECT', 'Pesanan')->once()->andReturnSelf();
        $query->shouldReceive('where')->with('SUBJECT', 'Siap Dikirim')->once()->andReturnSelf();
        $query->shouldReceive('search')->once()->andReturn(new Collection(['91', '105']));
        $this->assertSame([91, 105], $this->adapter($query)->searchMailbox('SINCE "01-Dec-2026" SUBJECT "Pesanan" SUBJECT "Siap Dikirim"'));
    }

    public static function invalidSearches(): array
    {
        return [[''], ['ALL'], ['SUBJECT "valid" OR ALL'], ['SINCE "date" junk']];
    }

    #[DataProvider('invalidSearches')]
    public function test_unsupported_search_cannot_reach_mailbox(string $criteria): void
    {
        $query = \Mockery::mock(WhereQuery::class);
        $query->shouldNotReceive('search');
        $this->expectException(\RuntimeException::class);
        $this->adapter($query)->searchMailbox($criteria);
    }

    public function test_message_html_and_date_are_mapped_without_network(): void
    {
        $query = \Mockery::mock(WhereQuery::class);
        $message = \Mockery::mock(Message::class);
        $message->shouldReceive('getHTMLBody')->once()->andReturn('<p>Synthetic</p>');
        $message->shouldReceive('getDate')->once()->andReturn(new Attribute('date', [Carbon::parse('2026-12-01 10:00:00')]));
        $query->shouldReceive('getMessageByUid')->with(91)->once()->andReturn($message);
        $mail = $this->adapter($query)->getMail(91);
        $this->assertSame('<p>Synthetic</p>', $mail->textHtml);
        $this->assertSame('2026-12-01 10:00:00', $mail->date);
    }

    public function test_lazy_connection_is_configured_once_and_does_not_mark_messages_read(): void
    {
        $this->app['env'] = 'local';
        config(['seratus.integrations_enabled' => true, 'seratus.mailbox.username' => 'synthetic@example.invalid', 'seratus.mailbox.password' => 'synthetic-not-a-real-password']);
        $manager = \Mockery::mock(ClientManager::class);
        $client = \Mockery::mock(Client::class);
        $folder = \Mockery::mock(Folder::class);
        $query = \Mockery::mock(WhereQuery::class);
        $manager->shouldReceive('make')->once()->with(config('seratus.mailbox'))->andReturn($client);
        $client->shouldReceive('connect')->once()->andReturnSelf();
        $client->shouldReceive('getFolder')->with('INBOX')->once()->andReturn($folder);
        $folder->shouldReceive('query')->twice()->andReturn($query);
        $query->shouldReceive('leaveUnread')->twice()->andReturnSelf();
        $query->shouldReceive('setFetchFlags')->with(false)->twice()->andReturnSelf();
        $query->shouldReceive('where')->with('TEXT', 'Synthetic')->twice()->andReturnSelf();
        $query->shouldReceive('search')->twice()->andReturn(new Collection([91]));
        $this->app->instance(ClientManager::class, $manager);
        $adapter = new InboundMailbox;
        $this->assertSame([91], $adapter->searchMailbox('TEXT "Synthetic"'));
        $this->assertSame([91], $adapter->searchMailbox('TEXT "Synthetic"'));
    }

    public function test_missing_credentials_fail_before_connection_is_created(): void
    {
        $this->app['env'] = 'local';
        config(['seratus.integrations_enabled' => true, 'seratus.mailbox.username' => null, 'seratus.mailbox.password' => null]);
        $manager = \Mockery::mock(ClientManager::class);
        $manager->shouldNotReceive('make');
        $this->app->instance(ClientManager::class, $manager);
        $this->expectException(\RuntimeException::class);
        (new InboundMailbox)->searchMailbox('TEXT "Synthetic"');
    }

    public function test_folder_is_reused_but_search_constraints_use_fresh_queries(): void
    {
        $this->app['env'] = 'local';
        config(['seratus.integrations_enabled' => true, 'seratus.mailbox.username' => 'synthetic@example.invalid', 'seratus.mailbox.password' => 'synthetic-placeholder']);
        $manager = \Mockery::mock(ClientManager::class);
        $client = \Mockery::mock(Client::class);
        $folder = \Mockery::mock(Folder::class);
        $first = \Mockery::mock(WhereQuery::class);
        $second = \Mockery::mock(WhereQuery::class);
        $manager->shouldReceive('make')->once()->andReturn($client);
        $client->shouldReceive('connect')->once()->andReturnSelf();
        $client->shouldReceive('getFolder')->with('INBOX')->once()->andReturn($folder);
        $folder->shouldReceive('query')->twice()->andReturn($first, $second);
        foreach ([$first, $second] as $query) {
            $query->shouldReceive('leaveUnread')->once()->andReturnSelf();
            $query->shouldReceive('setFetchFlags')->with(false)->once()->andReturnSelf();
        }
        $first->shouldReceive('where')->with('SUBJECT', 'First')->once()->andReturnSelf();
        $second->shouldReceive('where')->with('SUBJECT', 'Second')->once()->andReturnSelf();
        $first->shouldReceive('search')->once()->andReturn(new Collection([91]));
        $second->shouldReceive('search')->once()->andReturn(new Collection([105]));
        $this->app->instance(ClientManager::class, $manager);
        $adapter = new InboundMailbox;
        $this->assertSame([91], $adapter->searchMailbox('SUBJECT "First"'));
        $this->assertSame([105], $adapter->searchMailbox('SUBJECT "Second"'));
    }

    public function test_missing_inbox_is_not_cached_and_has_no_automatic_retry(): void
    {
        $this->app['env'] = 'local';
        config(['seratus.integrations_enabled' => true, 'seratus.mailbox.username' => 'synthetic@example.invalid', 'seratus.mailbox.password' => 'synthetic-placeholder']);
        $manager = \Mockery::mock(ClientManager::class);
        $client = \Mockery::mock(Client::class);
        $folder = \Mockery::mock(Folder::class);
        $query = \Mockery::mock(WhereQuery::class);
        $manager->shouldReceive('make')->once()->andReturn($client);
        $client->shouldReceive('connect')->once()->andReturnSelf();
        $client->shouldReceive('getFolder')->with('INBOX')->twice()->andReturn(null, $folder);
        $folder->shouldReceive('query')->once()->andReturn($query);
        $query->shouldReceive('leaveUnread')->once()->andReturnSelf();
        $query->shouldReceive('setFetchFlags')->with(false)->once()->andReturnSelf();
        $query->shouldReceive('where')->with('TEXT', 'Synthetic')->once()->andReturnSelf();
        $query->shouldReceive('search')->once()->andReturn(new Collection([91]));
        $this->app->instance(ClientManager::class, $manager);
        $adapter = new InboundMailbox;
        try {
            $adapter->searchMailbox('TEXT "Synthetic"');
            $this->fail('A missing INBOX must fail without retry or cursor progress.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Seratus INBOX is unavailable.', $error->getMessage());
        }
        // A separate invocation may discover INBOX again; the failed result was
        // not cached and the previous operation did not retry itself.
        $this->assertSame([91], $adapter->searchMailbox('TEXT "Synthetic"'));
    }

    public function test_cached_real_sdk_folder_still_creates_independent_unread_queries_without_network(): void
    {
        $this->app['env'] = 'local';
        config(['seratus.integrations_enabled' => true, 'seratus.mailbox.username' => 'synthetic@example.invalid', 'seratus.mailbox.password' => 'synthetic-placeholder']);
        $client = \Mockery::mock(Client::class);
        $client->extensions = [];
        $client->shouldReceive('getConfig')->andReturn(Config::make([]));
        $client->shouldReceive('getDefaultEvents')->with('message')->andReturn([]);
        $client->shouldReceive('getDefaultEvents')->with('folder')->andReturn([]);
        $client->shouldReceive('connect')->once()->andReturnSelf();
        $client->shouldReceive('checkConnection')->twice()->andReturn(true);
        $client->shouldReceive('openFolder')->with('INBOX')->twice()->andReturn([]);
        $client->shouldNotReceive('getConnection');
        $folder = new Folder($client, 'INBOX', '/', []);
        $client->shouldReceive('getFolder')->with('INBOX')->once()->andReturn($folder);
        $manager = \Mockery::mock(ClientManager::class);
        $manager->shouldReceive('make')->once()->andReturn($client);
        $this->app->instance(ClientManager::class, $manager);
        $adapter = new class extends InboundMailbox {
            public function freshQuery(): WhereQuery { return $this->query(); }
        };
        $first = $adapter->freshQuery();
        $first->where('SUBJECT', 'First');
        $second = $adapter->freshQuery();
        $this->assertNotSame($first, $second);
        $this->assertCount(0, $second->getQuery());
        $second->where('SUBJECT', 'Second');
        $this->assertSame('SUBJECT "First"', $first->generate_query());
        $this->assertSame('SUBJECT "Second"', $second->generate_query());
        foreach ([$first, $second] as $query) {
            $this->assertSame(IMAP::FT_PEEK, $query->getFetchOptions());
            $this->assertFalse($query->getFetchFlags());
            $this->assertSame(IMAP::ST_UID, $query->getSequence());
        }
    }

    private function timedAdapter(array $times): InboundMailbox
    {
        return new class($times) extends InboundMailbox {
            public function __construct(private array $times) {}
            protected function monotonicMilliseconds(): float { return array_shift($this->times); }
            public function measure(string $operation, \Closure $callback): mixed { return $this->observe($operation, $callback); }
        };
    }

    public function test_fast_operations_do_not_add_routine_logs(): void
    {
        Log::shouldReceive('warning')->never();
        $adapter = $this->timedAdapter([0, 4_999]);
        $this->assertSame('synthetic', $adapter->measure('search', fn () => 'synthetic'));
    }

    public function test_slow_operation_log_contains_only_stage_and_duration(): void
    {
        Log::shouldReceive('warning')->once()->with('Seratus IMAP operation slow.', ['operation' => 'search', 'duration_ms' => 5_000]);
        $adapter = $this->timedAdapter([10, 5_010]);
        $this->assertSame(91, $adapter->measure('search', fn () => 91));
    }

    public function test_failure_log_omits_exception_message_and_preserves_original_error(): void
    {
        $error = new \RuntimeException('synthetic private email body and credentials');
        Log::shouldReceive('warning')->once()->with('Seratus IMAP operation failed.',
            ['operation' => 'connect', 'duration_ms' => 30_000, 'error_type' => 'RuntimeException']);
        try {
            $this->timedAdapter([0, 30_000])->measure('connect', fn () => throw $error);
            $this->fail('The failed IMAP operation must not become a successful import.');
        } catch (\RuntimeException $actual) {
            $this->assertSame($error, $actual);
        }
    }

    public function test_logging_failure_cannot_fail_a_successful_operation_or_mask_its_error(): void
    {
        Log::shouldReceive('warning')->twice()->andThrow(new \RuntimeException('synthetic logging failure'));
        $this->assertSame(91, $this->timedAdapter([0, 6_000])->measure('search', fn () => 91));
        $original = new \RuntimeException('synthetic IMAP failure');
        try {
            $this->timedAdapter([0, 1_000])->measure('connect', fn () => throw $original);
            $this->fail('Expected original IMAP error.');
        } catch (\RuntimeException $actual) {
            $this->assertSame($original, $actual);
        }
    }
}
