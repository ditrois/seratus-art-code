<?php

namespace Tests\Feature;

use App\Services\InboundMailbox;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Webklex\PHPIMAP\Attribute;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Folder;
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
        $client->shouldReceive('getFolder')->with('INBOX')->twice()->andReturn($folder);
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
}
