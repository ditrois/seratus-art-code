<?php

namespace Tests\Feature;

use App\Models\GlobalData;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Services\InboundMailbox;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SqliteWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('superadmin');
        $this->actingAs($user);
    }

    public static function pages(): array
    {
        return array_map(fn ($path) => [$path], [
            '/dashboard', '/transaction', '/transaction/list/done', '/expense',
            '/other-income', '/kas', '/user', '/role', '/permission', '/calculator',
            '/setting', '/profile', '/report/2026/12', '/global-data?key=laba-2026-12',
        ]);
    }

    #[DataProvider('pages')]
    public function test_main_pages_render_on_sqlite(string $path): void
    {
        $this->withoutExceptionHandling()->get($path)->assertOk();
    }

    public function test_transaction_and_children_lifecycle_and_dashboard_totals(): void
    {
        $data = ['unique_code' => 'SQLITE-QA', 'description' => 'Synthetic QA', 'date' => '2026-12-01', 'source' => 'wa'];
        $this->post('/transaction', $data)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $transaction = Transaction::sole();
        $this->get('/transaction/'.$transaction->id)->assertOk();
        foreach (['sale' => 100000, 'production' => 20000, 'expense' => 5000, 'other-income' => 10000] as $resource => $amount) {
            $payload = ['transaction_id' => $transaction->id, 'amount' => $amount, 'description' => 'Synthetic '.$resource, 'date' => '2026-12-01'];
            $this->post('/'.$resource, $payload)->assertSessionHasNoErrors()->assertSessionMissing('error');
            $table = ['sale' => 'sales', 'production' => 'productions', 'expense' => 'expenses', 'other-income' => 'other_incomes'][$resource];
            $this->assertDatabaseHas($table, ['transaction_id' => $transaction->id, 'amount' => $amount]);
            $id = DB::table($table)->value('id');
            $this->put('/'.$resource.'/'.$id, $payload)->assertSessionMissing('error');
            $this->assertDatabaseHas($table, ['id' => $id, 'amount' => $amount]);
        }
        $this->put('/transaction/'.$transaction->id, $data + ['status' => 'done', 'closed_at' => '2026-12-02'])->assertSessionMissing('error');
        $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'status' => 'done']);
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->component('Dashboard')
            ->where('total_pemasukan', 110000)->where('total_pengeluaran', 25000)->where('laba', 85000));
        $this->get('/transaction/list/done?search=SQLITE-QA&field=id&order=desc&perPage=5')->assertOk();
        $this->get('/report/2026/12')->assertInertia(fn (Assert $page) => $page->where('laba', 85000));
        $pdf = $this->get('/report/2026/12/download')->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        foreach (['sale' => 'sales', 'production' => 'productions', 'expense' => 'expenses', 'other-income' => 'other_incomes'] as $resource => $table) {
            $id = DB::table($table)->value('id');
            $this->delete('/'.$resource.'/'.$id)->assertSessionMissing('error');
            $this->assertSoftDeleted($table, ['id' => $id]);
        }
        $this->delete('/transaction/'.$transaction->id)->assertSessionMissing('error');
        $this->assertSoftDeleted('transactions', ['id' => $transaction->id]);
    }

    public function test_novica_source_matches_existing_source_schema_and_form(): void
    {
        $this->post('/transaction', ['unique_code' => 'NOVICA-QA', 'description' => 'Synthetic Novica', 'date' => '2026-12-01', 'source' => 'novica'])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertDatabaseHas('transactions', ['unique_code' => 'NOVICA-QA', 'source' => 'novica']);
    }

    public function test_cash_settings_locale_and_import_cursors(): void
    {
        $cash = ['amount' => 50000, 'description' => 'QA cash', 'type' => 'masuk', 'date' => '2026-12-01'];
        $this->post('/kas', $cash)->assertSessionMissing('error');
        $id = DB::table('saldos')->value('id');
        $this->put('/kas/'.$id, array_replace($cash, ['amount' => 40000]))->assertSessionMissing('error');
        $this->assertDatabaseHas('saldos', ['id' => $id, 'amount' => 40000]);
        $this->post('/kas/tambah-kas/keluar', ['laba' => 10000, 'description' => 'QA out'])->assertSessionMissing('error');
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('saldo', 30000));
        $this->postJson('/setting/update', ['maksimalSaldoKas' => 25000])->assertOk();
        $this->assertDatabaseHas('settings', ['key' => 'maksimal_saldo_kas', 'value' => 25000]);
        $this->postJson('/global-data/update', ['key' => 'laba-2026-12', 'value' => 'clicked'])->assertOk();
        $this->getJson('/global-data?key=laba-2026-12')->assertJson(['value' => 'clicked']);
        $this->get('/setLang/id')->assertRedirect();
        $this->assertEquals('id', session('locale'));
        $this->delete('/kas/'.$id)->assertSessionMissing('error');
        $this->assertDatabaseMissing('saldos', ['id' => $id]);
    }

    public function test_sqlite_integrity_and_transaction_rollback(): void
    {
        $this->assertSame('sqlite', DB::getDriverName());
        $this->assertEquals(1, DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        $this->assertSame('ok', DB::selectOne('PRAGMA integrity_check')->integrity_check);
        try {
            DB::transaction(function () {
                GlobalData::create(['key' => 'rollback-test', 'value' => 'must not persist']);
                throw new \RuntimeException('Synthetic failure');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('Synthetic failure', $e->getMessage());
        }
        $this->assertDatabaseMissing('global_data', ['key' => 'rollback-test']);
    }

    public function test_user_role_permission_crud_and_authorization(): void
    {
        $this->post('/permission', ['name' => 'qa permission'])->assertSessionMissing('error')->assertSessionHasNoErrors();
        $permission = Permission::whereName('qa permission')->sole();
        $this->put('/permission/'.$permission->id, ['name' => 'qa updated'])->assertSessionMissing('error')->assertSessionHasNoErrors();
        $this->post('/role', ['name' => 'qa-role', 'permissions' => ['qa updated']])->assertSessionMissing('error')->assertSessionHasNoErrors();
        $role = Role::whereName('qa-role')->sole();
        $this->put('/role/'.$role->id, ['name' => 'qa-role-updated', 'permissions' => ['qa updated']])->assertSessionMissing('error')->assertSessionHasNoErrors();
        $payload = ['name' => 'QA user', 'email' => 'qa-user@example.invalid', 'password' => 'synthetic-test-password', 'password_confirmation' => 'synthetic-test-password', 'role' => 'qa-role-updated'];
        $this->post('/user', $payload)->assertSessionMissing('error')->assertSessionHasNoErrors();
        $user = User::whereEmail($payload['email'])->sole();
        $this->put('/user/'.$user->id, array_replace($payload, ['name' => 'QA changed']))->assertSessionMissing('error')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'QA changed']);
        $this->delete('/user/'.$user->id)->assertSessionMissing('error');
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->delete('/role/'.$role->id)->assertSessionMissing('error');
        $this->delete('/permission/'.$permission->id)->assertSessionMissing('error');
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $this->actingAs($operator)->post('/permission', ['name' => 'forbidden'])->assertForbidden();
        $this->assertDatabaseMissing('permissions', ['name' => 'forbidden']);
    }

    public function test_testing_cannot_enable_mailbox_or_scheduled_imports(): void
    {
        config(['seratus.integrations_enabled' => true]);
        $this->assertCount(0, app(Schedule::class)->events());
        $this->expectException(\RuntimeException::class);
        app(InboundMailbox::class);
    }

    public function test_http_integrations_are_blocked_and_mail_is_local(): void
    {
        $this->assertSame('array', config('mail.default'));
        $this->assertFalse(config('inertia.ssr.enabled'));
        $this->expectException(StrayRequestException::class);
        Http::get('https://example.invalid/seratus-no-network');
    }
}
