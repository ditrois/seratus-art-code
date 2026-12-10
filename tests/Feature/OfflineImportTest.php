<?php

namespace Tests\Feature;

use App\Http\Services\FetchEmailService;
use App\Models\GlobalData;
use App\Models\Sale;
use App\Models\Transaction;
use App\Services\InboundMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OfflineImportTest extends TestCase
{
    use RefreshDatabase;

    public static function messages(): array
    {
        return [
            ['fetchTokped', 'last_tokped_email_fetch', 'INV/20261201/MPL/QA123 1 Desember 2026 <p class="p-prod-name">QA wood</p><p class="p-prod-qty-price">2 x Rp50.000</p>'],
            ['fetchEtsy', 'last_etsy_email_fetch', 'order number is: <a>123456789</a> Paid via Etsy Payments on 01 Dec, 2026 <div><a>QA wood</a></div><div>Quantity: 2</div><div>Price: Rp 50,000</div>'],
            ['fetchShopee', 'last_shopee_email_fetch', '#261201ABCDEFGH 1/12/2026 <td>1. QA wood</td><td>Jumlah:</td><td>2</td><td>Harga:</td><td>Rp 50.000</td>'],
        ];
    }

    protected function mailbox(string $html): void
    {
        $mailbox = \Mockery::mock(InboundMailbox::class);
        $mailbox->shouldReceive('searchMailbox')->andReturn([1]);
        $mailbox->shouldReceive('getMail')->with(1)->andReturn((object) ['textHtml' => $html, 'date' => '2026-12-01 10:00:00']);
        $this->app->instance(InboundMailbox::class, $mailbox);
    }

    #[DataProvider('messages')]
    public function test_offline_message_import_and_replay_without_duplicates(string $method, string $key, string $html): void
    {
        GlobalData::create(['key' => $key, 'value' => '2026-12-01']);
        $this->mailbox($html);
        app(FetchEmailService::class)->$method();
        app(FetchEmailService::class)->$method();
        $this->assertSame(1, Transaction::count());
        $this->assertSame(1, Sale::count());
        $this->assertEquals(100000, Sale::sum('amount'));
        $this->assertSame('2026-12-01', substr(Transaction::sole()->getRawOriginal('date'), 0, 10));
        $this->assertDatabaseHas('global_data', ['key' => $key, 'value' => date('d-M-Y')]);
    }

    public function test_mailbox_failure_does_not_advance_cursor(): void
    {
        GlobalData::create(['key' => 'last_etsy_email_fetch', 'value' => '2026-12-01']);
        $mailbox = \Mockery::mock(InboundMailbox::class);
        $mailbox->shouldReceive('searchMailbox')->andThrow(new \RuntimeException('Synthetic offline failure'));
        $this->app->instance(InboundMailbox::class, $mailbox);
        try {
            app(FetchEmailService::class)->fetchEtsy();
            $this->fail('Expected mailbox failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Synthetic offline failure', $e->getMessage());
        }
        $this->assertDatabaseHas('global_data', ['key' => 'last_etsy_email_fetch', 'value' => '2026-12-01']);
        $this->assertSame(0, Transaction::count());
    }

    public function test_overlapping_shopee_searches_fetch_each_uid_once(): void
    {
        GlobalData::create(['key' => 'last_shopee_email_fetch', 'value' => '2026-12-01']);
        $mailbox = \Mockery::mock(InboundMailbox::class);
        $mailbox->shouldReceive('searchMailbox')->twice()->andReturn([1, 1], [1]);
        $mailbox->shouldReceive('getMail')->with(1)->once()->andReturn((object) [
            'textHtml' => self::messages()[2][2], 'date' => '2026-12-01 10:00:00',
        ]);
        $this->app->instance(InboundMailbox::class, $mailbox);
        app(FetchEmailService::class)->fetchShopee();
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('sales', 1);
        $this->assertEquals(100000, Sale::sum('amount'));
        $this->assertDatabaseHas('global_data', ['key' => 'last_shopee_email_fetch', 'value' => date('d-M-Y')]);
    }

    public function test_distinct_message_uids_with_same_invoice_still_use_existing_invoice_deduplication(): void
    {
        GlobalData::create(['key' => 'last_shopee_email_fetch', 'value' => '2026-12-01']);
        $mailbox = \Mockery::mock(InboundMailbox::class);
        $mailbox->shouldReceive('searchMailbox')->twice()->andReturn([1, 2], [2]);
        foreach ([1, 2] as $uid) {
            $mailbox->shouldReceive('getMail')->with($uid)->once()->andReturn((object) [
                'textHtml' => self::messages()[2][2], 'date' => '2026-12-01 10:00:00',
            ]);
        }
        $this->app->instance(InboundMailbox::class, $mailbox);
        app(FetchEmailService::class)->fetchShopee();
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('sales', 1);
        $this->assertEquals(100000, Sale::sum('amount'));
        $this->assertDatabaseHas('global_data', ['key' => 'last_shopee_email_fetch', 'value' => date('d-M-Y')]);
    }

    public function test_late_batch_failure_keeps_cursor_and_retry_preserves_earlier_commit_without_duplicates(): void
    {
        GlobalData::create(['key' => 'last_shopee_email_fetch', 'value' => '2026-12-01']);
        $first = self::messages()[2][2];
        $second = str_replace('261201ABCDEFGH', '261201ABCDEFGI', $first);
        $mailbox = \Mockery::mock(InboundMailbox::class);
        $mailbox->shouldReceive('searchMailbox')->times(4)->andReturn([1, 2]);
        $mailbox->shouldReceive('getMail')->with(1)->twice()->andReturn((object) [
            'textHtml' => $first, 'date' => '2026-12-01 10:00:00',
        ]);
        $attempt = 0;
        $mailbox->shouldReceive('getMail')->with(2)->twice()->andReturnUsing(function () use (&$attempt, $second) {
            if (++$attempt === 1) {
                throw new \RuntimeException('Synthetic later-message failure');
            }
            return (object) ['textHtml' => $second, 'date' => '2026-12-01 10:00:00'];
        });
        $this->app->instance(InboundMailbox::class, $mailbox);
        try {
            app(FetchEmailService::class)->fetchShopee();
            $this->fail('Expected later-message failure.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic later-message failure', $error->getMessage());
        }
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseHas('global_data', ['key' => 'last_shopee_email_fetch', 'value' => '2026-12-01']);
        app(FetchEmailService::class)->fetchShopee();
        $this->assertDatabaseCount('transactions', 2);
        $this->assertDatabaseCount('sales', 2);
        $this->assertEquals(200000, Sale::sum('amount'));
        $this->assertDatabaseHas('global_data', ['key' => 'last_shopee_email_fetch', 'value' => date('d-M-Y')]);
    }

    #[DataProvider('messages')]
    public function test_malformed_message_is_rejected_without_data_or_cursor_changes(string $method, string $key, string $unused): void
    {
        GlobalData::create(['key' => $key, 'value' => '2026-12-01']);
        $this->mailbox('<p>Unsupported synthetic message format</p>');
        try {
            app(FetchEmailService::class)->$method();
            $this->fail('Malformed message should be rejected');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('format is incomplete', $e->getMessage());
        }
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseHas('global_data', ['key' => $key, 'value' => '2026-12-01']);
    }

    public function test_global_import_lock_skips_overlapping_provider_without_reading_mailbox(): void
    {
        $lock = fopen(storage_path('framework/seratus-email-import.lock'), 'c');
        $this->assertTrue(flock($lock, LOCK_EX | LOCK_NB));
        $mailbox = \Mockery::mock(InboundMailbox::class);
        $mailbox->shouldNotReceive('searchMailbox');
        $this->app->instance(InboundMailbox::class, $mailbox);
        try {
            foreach (['fetchTokped', 'fetchEtsy', 'fetchShopee'] as $method) {
                $this->assertFalse(app(FetchEmailService::class)->$method());
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $this->assertSame(0, Transaction::count());
    }

    public static function shopeeMonths(): array
    {
        $cases = [];
        foreach (['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'] as $i => $month) {
            $cases[] = [$month, sprintf('2026-%02d-01', $i + 1)];
        }

        return $cases;
    }

    #[DataProvider('shopeeMonths')]
    public function test_shopee_indonesian_month_and_single_digit_day_are_preserved(string $month, string $expected): void
    {
        GlobalData::create(['key' => 'last_shopee_email_fetch', 'value' => '2026-01-01']);
        $this->mailbox('#261201ABCDEFGH 1 '.$month.' 2026 <td>1. QA wood</td><td>Jumlah:</td><td>2</td><td>Harga:</td><td>Rp 50.000</td>');
        app(FetchEmailService::class)->fetchShopee();
        $this->assertSame($expected, substr(Transaction::sole()->getRawOriginal('date'), 0, 10));
    }

    #[DataProvider('messages')]
    public function test_child_write_failure_rolls_back_parent_and_preserves_cursor(string $method, string $key, string $html): void
    {
        GlobalData::create(['key' => $key, 'value' => '2026-12-01']);
        $this->mailbox($html);
        $dispatcher = Sale::getEventDispatcher();
        Sale::setEventDispatcher(clone $dispatcher);
        Sale::creating(fn () => throw new \RuntimeException('Synthetic child failure'));
        try {
            app(FetchEmailService::class)->$method();
            $this->fail('Expected child failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Synthetic child failure', $e->getMessage());
        } finally {
            Sale::setEventDispatcher($dispatcher);
        }
        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, Sale::count());
        $this->assertDatabaseHas('global_data', ['key' => $key, 'value' => '2026-12-01']);
    }
}
