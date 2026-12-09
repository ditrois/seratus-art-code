<?php

namespace Tests\Feature;

use App\Models\GlobalData;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
    }

    private function actor(?string $role = null): User
    {
        $user = User::factory()->create();
        if ($role) {
            $user->assignRole($role);
        }
        $this->actingAs($user);
        return $user;
    }

    private function userInput(string $role = 'operator'): array
    {
        return ['name' => 'Synthetic managed user', 'email' => 'managed@example.invalid',
            'password' => 'synthetic-long-password', 'password_confirmation' => 'synthetic-long-password', 'role' => $role];
    }

    public function test_unverified_staff_are_stopped_before_financial_actions(): void
    {
        $user = $this->actor('superadmin');
        $user->forceFill(['email_verified_at' => null])->save();
        $this->get('/dashboard')->assertRedirect('/verify-email');
        $this->getJson('/transaction')->assertForbidden();
        $this->postJson('/setting/update', ['maksimalSaldoKas' => 100])->assertForbidden();
    }

    public function test_verified_account_without_staff_role_has_no_business_access(): void
    {
        $this->actor();
        foreach (['/dashboard', '/transaction', '/kas', '/setting', '/user', '/role', '/calculator'] as $path) {
            $this->getJson($path)->assertForbidden();
        }
    }

    public function test_operator_read_access_does_not_grant_write_or_administration(): void
    {
        $operator = $this->actor('operator');
        $operator->givePermissionTo(['create user', 'update user', 'delete user']);
        $this->get('/dashboard')->assertOk();
        $this->getJson('/global-data?key=laba-2026-12')->assertOk();
        foreach (['/transaction', '/sale', '/production', '/expense', '/other-income', '/kas', '/setting/update', '/global-data/update', '/transaction/fetch-email', '/user', '/role', '/permission'] as $path) {
            $this->postJson($path, [])->assertForbidden();
        }
        $this->get('/transaction')->assertInertia(fn (Assert $page) => $page
            ->where('auth.can.write-finance', false)->where('auth.can.create user', false));
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_admin_provisions_only_lower_privilege_accounts(): void
    {
        $this->actor('admin');
        $this->postJson('/user', $this->userInput('superadmin'))->assertForbidden();
        $this->postJson('/user', $this->userInput('admin'))->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'managed@example.invalid']);
        $this->post('/user', $this->userInput())->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertTrue(User::whereEmail('managed@example.invalid')->sole()->hasExactRoles(['operator']));
    }

    public function test_managed_accounts_keep_case_insensitive_email_uniqueness_on_sqlite(): void
    {
        $this->actor('superadmin');
        User::factory()->create(['email' => 'managed@example.invalid']);
        $input = $this->userInput(); $input['email'] = 'MANAGED@example.invalid';
        $this->postJson('/user', $input)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(1, User::where('email', 'managed@example.invalid')->count());
    }

    public function test_administrator_changing_an_email_clears_its_verified_status(): void
    {
        $target = User::factory()->create(); $target->assignRole('operator');
        $this->actor('superadmin');
        $this->put('/user/'.$target->id, $this->userInput())->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertNull($target->fresh()->getRawOriginal('email_verified_at'));
    }

    public function test_demo_seed_is_synthetic_verified_and_idempotent(): void
    {
        $seed = new \Database\Seeders\UserSeeder;
        $seed->run(); $seed->run();
        $this->assertDatabaseCount('users', 3);
        foreach (User::all() as $user) {
            $this->assertStringEndsWith('@example.invalid', $user->email);
            $this->assertTrue($user->hasVerifiedEmail());
            $this->assertFalse(Hash::check('password', $user->password));
        }
    }

    public function test_admin_cannot_modify_or_delete_a_higher_privilege_target(): void
    {
        $root = User::factory()->create(); $root->assignRole('superadmin');
        $this->actor('admin');
        $input = $this->userInput(); $input['email'] = $root->email;
        $this->putJson('/user/'.$root->id, $input)->assertForbidden();
        $this->deleteJson('/user/'.$root->id)->assertForbidden();
        $this->postJson('/user/destroy-bulk', ['id' => [$root->id]])->assertForbidden();
        $this->assertTrue($root->fresh()->hasRole('superadmin'));
    }

    public function test_bulk_authorization_is_atomic_and_protects_self(): void
    {
        $actor = $this->actor('superadmin');
        $other = User::factory()->create(); $other->assignRole('operator');
        $this->postJson('/user/destroy-bulk', ['id' => [$other->id, $actor->id]])->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $other->id]);
        $this->deleteJson('/user/'.$actor->id)->assertForbidden();
        $input = $this->userInput('operator'); $input['email'] = $actor->email;
        $this->putJson('/user/'.$actor->id, $input)->assertForbidden();
        $actor->forceFill(['password' => Hash::make('synthetic-confirmation')])->save();
        $this->deleteJson('/profile', ['password' => 'synthetic-confirmation'])->assertForbidden();
    }

    public function test_system_roles_cannot_be_renamed_or_deleted(): void
    {
        $this->actor('superadmin');
        foreach (['superadmin', 'admin', 'operator'] as $name) {
            $role = Role::whereName($name)->sole();
            $this->putJson('/role/'.$role->id, ['name' => 'renamed-'.$name, 'permissions' => ['read user']])->assertForbidden();
            $this->deleteJson('/role/'.$role->id)->assertForbidden();
            $this->postJson('/role/destroy-bulk', ['id' => [$role->id]])->assertForbidden();
            $this->assertDatabaseHas('roles', ['name' => $name]);
        }
    }

    public function test_report_state_cannot_overwrite_import_cursors_or_arbitrary_keys(): void
    {
        $this->actor('superadmin');
        GlobalData::create(['key' => 'last_etsy_email_fetch', 'value' => '01-Dec-2026']);
        foreach (['last_etsy_email_fetch', 'anything', 'laba-2026-13'] as $key) {
            $this->postJson('/global-data/update', ['key' => $key, 'value' => 'clicked'])->assertUnprocessable();
            $this->getJson('/global-data?key='.$key)->assertUnprocessable();
        }
        $this->postJson('/global-data/update', ['key' => 'laba-2026-12', 'value' => 'not-a-state'])->assertUnprocessable();
        $this->postJson('/global-data/update', ['key' => 'laba-2026-12', 'value' => 'clicked'])->assertOk();
        $this->assertDatabaseHas('global_data', ['key' => 'last_etsy_email_fetch', 'value' => '01-Dec-2026']);
    }

    public function test_financial_payloads_reject_invalid_types_and_allow_documented_signed_adjustments(): void
    {
        $this->actor('admin');
        foreach (['/sale', '/production', '/expense', '/other-income', '/kas'] as $path) {
            $this->postJson($path, ['amount' => 'not-money', 'description' => ['not-text'], 'date' => 'not-a-date'])->assertUnprocessable();
        }
        $this->postJson('/production', ['transaction_id' => 99999, 'amount' => 1, 'description' => 'QA', 'date' => '2026-12-01'])->assertUnprocessable();
        $this->postJson('/kas', ['amount' => 1, 'description' => 'QA', 'date' => '2026-12-01', 'type' => 'other'])->assertUnprocessable();
        $this->postJson('/kas/tambah-kas/other', ['laba' => 1, 'description' => 'QA'])->assertUnprocessable();
        $this->post('/expense', ['amount' => -100, 'description' => 'Synthetic signed correction', 'date' => '2026-12-01'])->assertSessionHasNoErrors()->assertSessionMissing('error');
    }

    public function test_import_is_post_only_authorized_and_rate_limited_without_running_provider(): void
    {
        $this->actor('admin');
        $this->getJson('/transaction/fetch-email')->assertMethodNotAllowed();
        $route = app('router')->getRoutes()->getByName('transaction.fetch-email');
        $this->assertSame(['POST'], $route->methods());
        $this->assertContains('throttle:3,1', $route->gatherMiddleware());
        $this->assertContains('web', $route->gatherMiddleware());
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_import_rate_limit_does_not_execute_a_fourth_offline_attempt(): void
    {
        $this->actor('admin');
        $service = \Mockery::mock(\App\Http\Services\FetchEmailService::class);
        foreach (['fetchTokped', 'fetchEtsy', 'fetchShopee'] as $method) {
            $service->shouldReceive($method)->times(3);
        }
        $this->app->instance(\App\Http\Services\FetchEmailService::class, $service);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/transaction/fetch-email')->assertOk();
        }
        $this->postJson('/transaction/fetch-email')->assertStatus(429);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_builtin_administration_permissions_are_protected(): void
    {
        $this->actor('superadmin');
        $permission = \App\Models\Permission::whereName('read user')->sole();
        $this->putJson('/permission/'.$permission->id, ['name' => 'renamed'])->assertForbidden();
        $this->deleteJson('/permission/'.$permission->id)->assertForbidden();
        $this->postJson('/permission/destroy-bulk', ['id' => [$permission->id]])->assertForbidden();
        $this->assertDatabaseHas('permissions', ['name' => 'read user']);
    }

    public function test_invalid_sort_keys_and_bulk_ids_are_rejected_before_queries(): void
    {
        $this->actor('admin');
        $this->getJson('/expense?field=unique_code')->assertUnprocessable();
        $this->getJson('/transaction?field=amount')->assertUnprocessable();
        $this->postJson('/transaction/destroy-bulk', ['id' => 'not-an-array'])->assertUnprocessable();
        $this->postJson('/user/destroy-bulk', ['id' => []])->assertUnprocessable();
    }

    public function test_unexpected_write_errors_do_not_expose_exception_text(): void
    {
        $this->actor('admin');
        $model = \App\Models\Expense::class;
        $dispatcher = $model::getEventDispatcher(); $model::setEventDispatcher(clone $dispatcher);
        $model::saving(fn () => throw new \RuntimeException('private-synthetic-detail'));
        try {
            $this->post('/expense', ['amount' => 1, 'description' => 'QA', 'date' => '2026-12-01'])
                ->assertSessionHas('error', fn ($text) => ! str_contains($text, 'private-synthetic-detail') && str_contains($text, 'Referensi'));
        } finally {
            $model::setEventDispatcher($dispatcher);
        }
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_production_environment_refuses_demo_account_seeding(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(\RuntimeException::class);
        (new \Database\Seeders\UserSeeder)->run();
    }

    public function test_database_seeding_refuses_production_before_any_role_write(): void
    {
        $before = Role::count();
        $this->app['env'] = 'production';
        try {
            (new \Database\Seeders\DatabaseSeeder)->run();
            $this->fail('Production demo seed must be rejected');
        } catch (\RuntimeException $exception) {
            $this->assertSame($before, Role::count());
        }
    }
}
