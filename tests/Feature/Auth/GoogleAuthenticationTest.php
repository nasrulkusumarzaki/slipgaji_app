<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use RuntimeException;
use Tests\TestCase;

class GoogleAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_google_user_is_created_and_logged_in(): void
    {
        Socialite::fake('google', GoogleUser::fake([
            'id' => 'google-123',
            'name' => 'Nama Google',
            'email' => 'google@example.com',
            'avatar' => 'https://example.com/avatar.jpg',
        ]));

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'google_id' => 'google-123',
            'name' => 'Nama Google',
            'email' => 'google@example.com',
            'foto' => 'https://example.com/avatar.jpg',
            'password' => null,
        ]);
        $this->assertNotNull(User::where('google_id', 'google-123')->value('email_verified_at'));
    }

    public function test_existing_email_account_is_linked_instead_of_duplicated(): void
    {
        $user = User::factory()->create(['email' => 'existing@example.com']);
        Socialite::fake('google', GoogleUser::fake([
            'id' => 'google-existing',
            'email' => 'existing@example.com',
        ]));

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'google_id' => 'google-existing',
        ]);
    }

    public function test_existing_google_id_logs_in_the_same_user(): void
    {
        $user = User::factory()->create([
            'email' => 'old@example.com',
            'google_id' => 'google-existing',
        ]);
        Socialite::fake('google', GoogleUser::fake([
            'id' => 'google-existing',
            'email' => 'new@example.com',
        ]));

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_google_login_does_not_replace_existing_profile_name_or_photo(): void
    {
        $user = User::factory()->create([
            'name' => 'Nama dari Profil',
            'email' => 'profile@example.com',
            'foto' => 'foto-profil/saya.jpg',
        ]);
        Socialite::fake('google', GoogleUser::fake([
            'id' => 'google-profile',
            'name' => 'Nama Google',
            'email' => 'profile@example.com',
            'avatar' => 'https://example.com/google.jpg',
        ]));

        $this->get('/auth/google/callback')->assertRedirect('/dashboard');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Nama dari Profil',
            'foto' => 'foto-profil/saya.jpg',
        ]);
    }

    public function test_google_callback_error_returns_to_login_with_a_friendly_message(): void
    {
        Log::shouldReceive('error')->once();
        Socialite::shouldReceive('driver')
            ->once()
            ->with('google')
            ->andThrow(new RuntimeException('Provider error'));

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect('/login');
        $response->assertSessionHas('error', 'Login dengan Google gagal. Silakan coba lagi.');
        $this->assertGuest();
    }

    public function test_google_cancellation_returns_to_login(): void
    {
        Log::shouldReceive('warning')->once();

        $response = $this->get('/auth/google/callback?error=access_denied');

        $response->assertRedirect('/login');
        $response->assertSessionHas('error', 'Login dengan Google dibatalkan atau tidak dapat dilanjutkan.');
        $this->assertGuest();
    }

    public function test_google_login_requires_an_email_address(): void
    {
        Log::shouldReceive('warning')->once();
        Socialite::fake('google', GoogleUser::fake([
            'id' => 'google-no-email',
            'email' => null,
        ]));

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect('/login');
        $response->assertSessionHas('error', 'Google tidak memberikan email. Pastikan email tersedia lalu coba lagi.');
        $this->assertGuest();
    }

    public function test_google_redirect_is_available_to_guests_and_redirects_authenticated_users_home(): void
    {
        $guestResponse = $this->get('/auth/google');
        $guestResponse->assertRedirect();
        $this->assertStringContainsString('accounts.google.com', $guestResponse->headers->get('Location'));

        $user = User::factory()->create();

        $this->actingAs($user)->get('/auth/google')->assertRedirect('/dashboard');
    }

    public function test_password_login_for_google_only_user_fails_with_a_validation_message(): void
    {
        $user = User::factory()->create(['password' => null]);

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'some-password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
