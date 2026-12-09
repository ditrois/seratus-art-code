<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(RouteServiceProvider::HOME);
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_ascii_email_login_remains_case_insensitive_on_sqlite(): void
    {
        $user = User::factory()->create(['email' => 'MixedCase@example.invalid']);
        $this->post('/login', ['email' => 'mixedcase@EXAMPLE.INVALID', 'password' => 'password'])
            ->assertSessionHasNoErrors()->assertRedirect(RouteServiceProvider::HOME);
        $this->assertAuthenticatedAs($user);
    }

    public function test_closed_registration_cannot_change_an_existing_case_insensitive_email(): void
    {
        User::factory()->create(['email' => 'existing@example.invalid']);
        $this->post('/register', ['name' => 'Synthetic duplicate', 'email' => 'EXISTING@example.invalid', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertNotFound();
        $this->assertDatabaseCount('users', 1);
        $this->assertGuest();
    }
}
