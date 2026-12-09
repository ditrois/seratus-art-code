<?php

namespace Tests\Feature;

use App\Http\Services\FetchEmailService;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CsvImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketplace_csv_positive_negative_linked_global_and_incomplete_rows(): void
    {
        $this->artisan('transaction:csv', ['path' => base_path('tests/Fixtures/marketplace.csv')])
            ->expectsOutput('Total records Added: 4')->expectsOutput('Total records skipped: 2')->assertSuccessful();
        $parent = Transaction::sole();
        $this->assertSame('CSV-QA-1', $parent->unique_code);
        $this->assertDatabaseHas('sales', ['transaction_id' => $parent->id, 'amount' => 100000]);
        $this->assertDatabaseHas('expenses', ['transaction_id' => $parent->id, 'amount' => 10000]);
        $this->assertDatabaseHas('other_incomes', ['transaction_id' => null, 'amount' => 5000]);
        $this->assertDatabaseHas('expenses', ['transaction_id' => null, 'amount' => 2000]);
    }

    public function test_operation_csv_existing_new_missing_and_global_paths(): void
    {
        $parent = Transaction::create(['unique_code' => 'CSV-QA-1', 'description' => 'QA parent', 'date' => '2026-12-01', 'status' => 'pending', 'source' => 'wa']);
        $this->artisan('transaction:operation-csv', ['path' => base_path('tests/Fixtures/operations.csv')])->assertSuccessful();
        $this->assertDatabaseCount('transactions', 2);
        $this->assertDatabaseHas('productions', ['transaction_id' => $parent->id, 'amount' => 20000]);
        $this->assertDatabaseHas('expenses', ['transaction_id' => $parent->id, 'amount' => 5000]);
        $this->assertDatabaseHas('sales', ['amount' => 90000]);
        $this->assertDatabaseHas('productions', ['amount' => 30000]);
        $this->assertDatabaseHas('expenses', ['transaction_id' => null, 'amount' => 2000]);
        $this->assertDatabaseMissing('transactions', ['unique_code' => 'NOT-FOUND']);
    }

    public function test_missing_csv_file_fails_without_writes(): void
    {
        foreach (['transaction:csv', 'transaction:operation-csv'] as $command) {
            $this->artisan($command, ['path' => base_path('tests/Fixtures/does-not-exist.csv')])->assertExitCode(1);
        }
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_all_email_commands_use_injected_offline_service(): void
    {
        $service = \Mockery::mock(FetchEmailService::class);
        foreach (['fetchTokped', 'fetchShopee', 'fetchEtsy'] as $method) {
            $service->shouldReceive($method)->once();
        }
        $this->app->instance(FetchEmailService::class, $service);
        foreach (['tokped', 'shopee', 'etsy'] as $source) {
            $this->artisan('fetch-email:'.$source)->assertSuccessful();
        }
    }
}
