<?php

namespace Tests\Feature;

use App\Console\Kernel;
use App\Http\Services\FetchEmailService;
use App\Models\Expense;
use App\Models\OtherIncome;
use App\Models\Permission;
use App\Models\Production;
use App\Models\Role;
use App\Models\Saldo;
use App\Models\Sale;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExtendedWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('superadmin');
        $this->actingAs($admin);
    }

    public function test_password_recovery_unknown_email_and_invalid_token_do_not_change_password(): void
    {
        $user = User::factory()->create();
        $password = $user->password;
        $this->app['auth']->forgetGuards();
        $this->post('/forgot-password', ['email' => 'unknown@example.invalid'])->assertSessionHasErrors('email');
        $this->post('/reset-password', ['email' => $user->email, 'token' => 'invalid-synthetic-token', 'password' => 'synthetic-password', 'password_confirmation' => 'synthetic-password'])->assertSessionHasErrors('email');
        $this->assertSame($password, $user->fresh()->password);
    }

    public function test_manual_import_route_only_calls_injected_offline_providers(): void
    {
        $service = \Mockery::mock(FetchEmailService::class);
        foreach (['fetchTokped', 'fetchEtsy', 'fetchShopee'] as $method) {
            $service->shouldReceive($method)->once();
        }
        $this->app->instance(FetchEmailService::class, $service);
        $this->post('/transaction/fetch-email')->assertOk();
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_non_superadmin_search_cannot_reveal_superadmin_records(): void
    {
        $hidden = User::factory()->create(['name' => 'HIDDEN-QA root']);
        $hidden->assignRole('superadmin');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        $this->get('/user?search=HIDDEN-QA')->assertInertia(fn (Assert $p) => $p->where('users.total', 0));
        $this->get('/role?search=superadmin')->assertForbidden();
    }

    public function test_invalid_pagination_sizes_fail_validation_instead_of_querying(): void
    {
        foreach (['/transaction', '/expense', '/other-income', '/kas', '/user', '/role', '/permission'] as $path) {
            foreach ([0, -1, 1.5, 100000] as $size) {
                $this->getJson($path.'?perPage='.$size)->assertUnprocessable();
            }
        }
    }

    private function transaction(string $code = 'QA-A', string $status = 'pending'): Transaction
    {
        return Transaction::create(['unique_code' => $code, 'description' => $code, 'source' => 'wa', 'date' => '2026-12-01', 'status' => $status, 'closed_at' => $status === 'done' ? '2026-12-02' : null]);
    }

    public function test_guest_cannot_read_or_write_internal_data_in_html_or_json(): void
    {
        $this->app['auth']->forgetGuards();
        foreach (['/dashboard', '/transaction', '/expense', '/other-income', '/kas', '/role', '/permission', '/setting', '/global-data', '/report/2026/12'] as $path) {
            $this->get($path)->assertRedirect('/login');
            $this->getJson($path)->assertUnauthorized();
        }
        $this->postJson('/transaction', [])->assertUnauthorized();
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_logout_guest_redirect_and_login_throttling(): void
    {
        $this->get('/login')->assertRedirect('/dashboard');
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        Event::fake([Lockout::class]);
        for ($i = 0; $i < 6; $i++) {
            $response = $this->post('/login', ['email' => 'blocked@example.invalid', 'password' => 'wrong']);
            $response->assertSessionHasErrors('email');
        }
        Event::assertDispatched(Lockout::class);
        $this->assertGuest();
    }

    public function test_verification_notification_is_local_and_verified_users_redirect(): void
    {
        Notification::fake();
        $unverified = User::factory()->create(['email_verified_at' => null]);
        $this->actingAs($unverified)->post('/email/verification-notification')->assertSessionHas('status', 'verification-link-sent');
        Notification::assertSentTo($unverified, VerifyEmail::class);
        $unverified->markEmailAsVerified();
        $this->get('/verify-email')->assertRedirect('/dashboard');
        $this->post('/email/verification-notification')->assertRedirect('/dashboard');
    }

    public function test_invalid_requests_have_validation_errors_without_writing(): void
    {
        foreach (['/transaction', '/sale', '/production', '/expense', '/other-income', '/user', '/role', '/permission'] as $path) {
            $this->postJson($path, [])->assertUnprocessable();
        }
        $this->postJson('/setting/update', ['maksimalSaldoKas' => 0])->assertUnprocessable();
        $this->postJson('/global-data/update', ['key' => '', 'value' => ''])->assertUnprocessable();
        $this->getJson('/transaction?order=invalid')->assertUnprocessable();
        $this->getJson('/user?field=unknown')->assertUnprocessable();
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_pending_done_search_sort_pagination_and_soft_deletes(): void
    {
        $a = $this->transaction('FIND-A');
        $b = $this->transaction('FIND-B');
        $done = $this->transaction('FIND-DONE', 'done');
        $deleted = $this->transaction('FIND-DELETED');
        $deleted->delete();
        $this->get('/transaction?search=FIND&field=unique_code&order=asc&perPage=1&page=2')
            ->assertInertia(fn (Assert $p) => $p->where('transactions.total', 2)->where('transactions.current_page', 2)->where('transactions.data.0.id', $b->id));
        $this->get('/transaction/list/done?search=FIND&field=unique_code&order=desc&perPage=1')
            ->assertInertia(fn (Assert $p) => $p->where('transactions.total', 1)->where('transactions.data.0.id', $done->id));
        $this->get('/transaction/'.$deleted->id)->assertNotFound();
        $this->post('/transaction/destroy-bulk', ['id' => [$a->id, $b->id]])->assertSessionHas('success');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);
    }

    public function test_global_expenses_income_cash_filters_and_linked_relationships(): void
    {
        $parent = $this->transaction();
        foreach (['expense' => Expense::class, 'other-income' => OtherIncome::class] as $path => $model) {
            $global = $model::create(['description' => 'FILTER global', 'amount' => 1000, 'date' => '2026-12-01']);
            $linked = $model::create(['description' => 'FILTER linked', 'amount' => 2000, 'date' => '2026-12-01', 'transaction_id' => $parent->id]);
            $this->assertSame($parent->id, $linked->transaction->id);
            $prop = $path === 'expense' ? 'expenses' : 'otherIncomes';
            $this->get('/'.$path.'?search=FILTER&field=amount&order=desc&perPage=1')->assertInertia(fn (Assert $p) => $p->where($prop.'.total', 1)->where($prop.'.data.0.id', $global->id));
        }
        foreach ([Sale::class, Production::class] as $model) {
            $item = $model::create(['description' => 'QA child', 'amount' => 1000, 'date' => '2026-12-01', 'transaction_id' => $parent->id]);
            $this->assertSame($parent->id, $item->transaction->id);
        }
        Saldo::create(['description' => 'FILTER kas', 'amount' => 1000, 'date' => '2026-12-01', 'type' => 'masuk']);
        $this->get('/kas?search=FILTER&field=amount&order=asc&perPage=1')->assertInertia(fn (Assert $p) => $p->where('saldos.total', 1));
    }

    public function test_admin_indexes_search_sort_and_bulk_delete_only_selected_rows(): void
    {
        foreach (['user', 'role', 'permission'] as $path) {
            $query = $path === 'user' ? 'name' : 'name';
            $this->get('/'.$path.'?search=admin&field='.$query.'&order=asc&perPage=1')->assertOk();
        }
        $user = User::factory()->create();
        $role = Role::create(['name' => 'QA temporary']);
        $permission = Permission::create(['name' => 'QA temporary']);
        foreach (['user' => $user, 'role' => $role, 'permission' => $permission] as $path => $record) {
            $this->post('/'.$path.'/destroy-bulk', ['id' => [$record->id]])->assertSessionHas('success');
            $this->assertDatabaseMissing($record->getTable(), ['id' => $record->id]);
        }
        $this->assertDatabaseHas('roles', ['name' => 'superadmin']);
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $this->actingAs($operator)->get('/user')->assertForbidden();
        $this->get('/role')->assertForbidden();
        foreach (['user', 'role', 'permission'] as $path) {
            $this->post('/'.$path.'/destroy-bulk', ['id' => [1]])->assertForbidden();
        }
    }

    public function test_report_month_global_amounts_zero_sales_and_pdf_totals_agree(): void
    {
        $parent = $this->transaction('REPORT-DONE', 'done');
        Sale::create(['transaction_id' => $parent->id, 'amount' => 100000, 'date' => '2026-12-01']);
        OtherIncome::create(['transaction_id' => $parent->id, 'amount' => 10000, 'description' => 'linked income', 'date' => '2026-12-01']);
        OtherIncome::create(['amount' => 5000, 'description' => 'global income', 'date' => '2026-12-01']);
        Expense::create(['amount' => 3000, 'description' => 'global cost', 'date' => '2026-12-01']);
        Expense::create(['amount' => 999999, 'description' => 'previous month', 'date' => '2026-11-01']);
        $this->get('/report/2026/12')->assertInertia(fn (Assert $p) => $p->where('total_pemasukan', 115000)->where('total_pengeluaran', 3000)->where('laba', 112000));
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->with('A4', 'landscape')->once()->andReturnSelf();
        $pdf->shouldReceive('download')->with('report_2026_12.pdf')->once()->andReturn(response('%PDF QA'));
        \PDF::shouldReceive('loadView')->once()->withArgs(function ($view, $data) {
            $this->assertSame('transaction', $view);
            $this->assertEquals(115000, $data['total_pemasukan']);
            $this->assertEquals(112000, $data['laba']);

            return true;
        })->andReturn($pdf);
        $this->withoutExceptionHandling()->get('/report/2026/12/download')->assertOk();
    }

    public function test_api_authentication_and_throttle_are_local_only(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $this->getJson('/api/user')->assertOk()->assertJsonPath('id', $user->id)->assertJsonMissingPath('password');
        $limiter = RateLimiter::limiter('api');
        $request = Request::create('/api/user');
        $this->assertSame(60, $limiter($request)->maxAttempts);
    }

    public function test_only_explicit_opt_in_in_non_staging_environment_registers_import_schedule(): void
    {
        $schedule = new Schedule;
        $kernel = new Kernel($this->app, $this->app['events']);
        $method = new \ReflectionMethod($kernel, 'schedule');
        // Registration only: no event is executed and HTTP remains fake/blocked.
        $this->app['env'] = 'local';
        config(['seratus.integrations_enabled' => true]);
        $method->invoke($kernel, $schedule);
        $this->assertCount(3, $schedule->events());
        foreach ($schedule->events() as $event) {
            $this->assertSame('* * * * *', $event->expression);
            $this->assertTrue($event->withoutOverlapping);
        }
    }

    public function test_admin_write_errors_roll_back_new_user_and_role(): void
    {
        $this->post('/user', ['name' => 'QA rejected', 'email' => 'rejected@example.invalid', 'password' => 'synthetic-password', 'password_confirmation' => 'synthetic-password', 'role' => 'does-not-exist'])
            ->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'rejected@example.invalid']);
        $this->post('/role', ['name' => 'QA rejected role', 'permissions' => ['does-not-exist']])->assertSessionHas('error');
        $this->assertDatabaseMissing('roles', ['name' => 'QA rejected role']);
    }

    public function test_missing_records_and_duplicate_codes_are_rejected(): void
    {
        $parent = $this->transaction('SAME');
        $this->postJson('/transaction', ['unique_code' => 'SAME', 'description' => 'QA duplicate', 'date' => '2026-12-01', 'source' => 'wa'])->assertUnprocessable();
        foreach (['transaction', 'sale', 'production', 'expense', 'other-income', 'kas'] as $path) {
            $this->delete('/'.$path.'/999999')->assertNotFound();
        }
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_empty_month_and_zero_sales_are_finite_and_standalone_data_is_included(): void
    {
        $parent = $this->transaction('ZERO', 'done');
        $this->assertSame(0, $parent->persentase_laba);
        $this->get('/report/2025/01')->assertInertia(fn (Assert $p) => $p->where('laba', 0)->where('persentase_laba_total', 0));
        OtherIncome::create(['description' => 'global QA', 'amount' => 5000, 'date' => '2026-12-01']);
        Expense::create(['description' => 'global QA expense', 'amount' => 1000, 'date' => '2026-12-01']);
        $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('laba', 4000));
    }
}
