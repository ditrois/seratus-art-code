<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Synthetic SQLite/login requests only; never uses real staff credentials. */
class StaffCutoverAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
    }

    public static function staffRoles(): array
    {
        return ['superadmin' => ['superadmin', true, true],
            'admin' => ['admin', true, false], 'operator' => ['operator', false, false]];
    }

    private function staff(string $role, bool $verified = true): User
    {
        $user = User::factory()->create(['email' => $role.'@example.invalid',
            'password' => Hash::make('synthetic-staff-password'),
            'email_verified_at' => $verified ? now() : null]);
        $user->assignRole($role);
        return $user;
    }

    #[DataProvider('staffRoles')]
    public function test_normal_login_preserves_role_boundaries(string $role, bool $write, bool $access): void
    {
        $user = $this->staff($role);
        $this->post('/login', ['email' => $user->email, 'password' => 'synthetic-staff-password'])
            ->assertSessionHasNoErrors()->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('auth.can.read-finance', true)->where('auth.can.write-finance', $write)
            ->where('auth.can.import-transactions', $write)->where('auth.can.manage-access', $access));
        foreach (['/transaction', '/expense', '/other-income', '/kas', '/calculator'] as $path) {
            $this->get($path)->assertOk();
        }
        $this->get('/setting')->assertStatus($write ? 200 : 403);
        $this->get('/user')->assertStatus($write ? 200 : 403);
        foreach (['/role', '/permission'] as $path) {
            $this->get($path)->assertStatus($access ? 200 : 403);
        }
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    #[DataProvider('staffRoles')]
    public function test_unverified_staff_login_never_bypasses_verification(string $role, bool $write, bool $access): void
    {
        $user = $this->staff($role, false);
        $this->post('/login', ['email' => $user->email, 'password' => 'synthetic-staff-password'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertRedirect('/verify-email');
        $this->getJson('/transaction')->assertForbidden();
        $this->postJson('/transaction/fetch-email')->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_login_does_not_grant_a_role_or_verify_an_account(): void
    {
        $user = User::factory()->create(['email' => 'no-role@example.invalid',
            'password' => Hash::make('synthetic-staff-password')]);
        $this->post('/login', ['email' => $user->email, 'password' => 'synthetic-staff-password']);
        $this->getJson('/dashboard')->assertForbidden();
        $this->assertCount(0, $user->fresh()->roles);
        $this->assertDatabaseCount('transactions', 0);
    }
}
