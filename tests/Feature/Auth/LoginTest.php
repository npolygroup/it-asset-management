<?php

namespace Tests\Feature\Auth;

use App\Enums\LoginEvent;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class LoginTest extends TestCase
{
    private function user(array $attributes = []): User
    {
        return $this->makeUser('it-officer', attributes: array_merge(['username' => 'officer1', 'email' => 'officer1@example.com'], $attributes));
    }

    public function test_login_page_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee('Sign in');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_user_can_login_with_username_and_login_is_recorded(): void
    {
        $user = $this->user();

        $this->post('/login', ['identifier' => 'officer1', 'password' => 'Password!123'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('login_histories', ['user_id' => $user->id, 'event' => LoginEvent::Login->value]);
    }

    public function test_user_can_login_with_email_case_insensitively(): void
    {
        $user = $this->user();

        $this->post('/login', ['identifier' => 'Officer1@Example.com', 'password' => 'Password!123'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_fails_with_generic_message_and_is_recorded(): void
    {
        $user = $this->user();

        $this->from('/login')->post('/login', ['identifier' => 'officer1', 'password' => 'wrong'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['identifier' => 'These credentials do not match our records.']);

        $this->assertGuest();
        $this->assertDatabaseHas('login_histories', ['user_id' => $user->id, 'event' => LoginEvent::Failed->value]);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $this->user(['is_active' => false]);

        $this->post('/login', ['identifier' => 'officer1', 'password' => 'Password!123'])
            ->assertSessionHasErrors('identifier');

        $this->assertGuest();
    }

    public function test_login_is_throttled_after_repeated_failures_even_with_correct_password(): void
    {
        $this->user();
        RateLimiter::clear('login:officer1|127.0.0.1');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['identifier' => 'officer1', 'password' => 'wrong']);
        }

        $this->post('/login', ['identifier' => 'officer1', 'password' => 'Password!123'])
            ->assertSessionHasErrors('identifier');

        $this->assertGuest();
        $this->assertTrue(LoginHistory::where('event', LoginEvent::LockedOut)->exists());
    }

    public function test_user_who_must_change_password_is_redirected_until_changed(): void
    {
        $user = $this->user(['must_change_password' => true]);

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('password.edit'));

        $this->actingAs($user)->put('/password', [
            'current_password' => 'Password!123',
            'password' => 'N3w-Secure#Pass',
            'password_confirmation' => 'N3w-Secure#Pass',
        ])->assertRedirect('/dashboard');

        $this->assertFalse($user->fresh()->must_change_password);
        $this->actingAs($user->fresh())->get('/dashboard')->assertOk();
    }

    public function test_weak_new_password_is_rejected(): void
    {
        $user = $this->user();

        $this->actingAs($user)->put('/password', [
            'current_password' => 'Password!123',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');
    }

    public function test_user_deactivated_mid_session_is_logged_out(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        $user->forceFill(['is_active' => false])->save();

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_logout_is_recorded(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertDatabaseHas('login_histories', ['user_id' => $user->id, 'event' => LoginEvent::Logout->value]);
    }
}
