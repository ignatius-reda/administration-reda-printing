<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.google', [
            'client_id' => 'test-client-id',
            'client_secret' => 'test-client-secret',
            'redirect' => 'http://127.0.0.1:8000/auth/google/callback',
            'allowed_emails' => ['owner@gmail.com'],
        ]);
    }

    public function test_whitelisted_google_user_can_authenticate_and_create_account(): void
    {
        Socialite::shouldReceive('driver->user')->once()->andReturn($this->googleUser('Owner@Gmail.com'));

        $response = $this->get('/auth/google/callback');

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertDatabaseHas('users', [
            'email' => 'owner@gmail.com',
            'name' => 'Owner Reda',
            'google_subject' => '123456789',
        ]);
    }

    public function test_new_google_account_reports_a_database_conflict_separately_from_linking(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unique('name');
        });
        User::factory()->create(['name' => 'Owner Reda']);
        Socialite::shouldReceive('driver->user')->once()->andReturn($this->googleUser());
        Log::spy();

        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors([
            'google' => 'Akun Google gagal dibuat karena bentrok data. Hubungi pengelola aplikasi.',
        ]);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'owner@gmail.com']);
        Log::shouldHaveReceived('warning')->with('Google account creation conflicted with a database unique index.', [
            'sqlstate' => '23000',
            'driver_code' => 19,
            'index' => null,
        ])->once();
    }

    public function test_google_popup_completes_with_the_existing_session_and_intended_destination(): void
    {
        $popup = str_repeat('a', 32);
        Socialite::shouldReceive('driver->redirect')->once()->andReturn(redirect('https://accounts.google.test'));
        Socialite::shouldReceive('driver->user')->once()->andReturn($this->googleUser());

        $this->withSession(['url.intended' => route('jobs.index')])
            ->get(route('auth.google.redirect', ['popup' => $popup]))
            ->assertRedirect('https://accounts.google.test');

        $response = $this->get('/auth/google/callback')
            ->assertOk()
            ->assertViewIs('auth.google-popup')
            ->assertViewHas('channel', 'reda-google-'.$popup)
            ->assertViewHas('destination', route('jobs.index'))
            ->assertSee('<a href="'.route('jobs.index').'" rel="noreferrer">', false)
            ->assertSessionMissing('auth.google_popup');

        $nonce = \Illuminate\Support\Facades\Vite::cspNonce();
        $response->assertSee('<script nonce="'.$nonce.'">', false);
        $this->assertStringContainsString("'nonce-".$nonce."'", $response->headers->get('Content-Security-Policy'));
        $this->assertAuthenticated();
    }

    public function test_google_popup_failure_preserves_the_retry_context_without_signing_in(): void
    {
        $popup = str_repeat('b', 32);
        Socialite::shouldReceive('driver->redirect')->once()->andReturn(redirect('https://accounts.google.test'));
        Socialite::shouldReceive('driver->user')->once()->andReturn($this->googleUser('unlisted@gmail.com'));

        $this->get(route('auth.google.redirect', ['popup' => $popup]))->assertRedirect('https://accounts.google.test');
        $this->get('/auth/google/callback')
            ->assertRedirect(route('login', ['popup' => $popup]))
            ->assertSessionHasErrors('google')
            ->assertSessionMissing('auth.google_popup');

        $this->assertGuest();
    }

    public function test_non_whitelisted_google_user_is_rejected(): void
    {
        Socialite::shouldReceive('driver->user')->once()->andReturn($this->googleUser('unlisted@gmail.com'));

        $response = $this->get('/auth/google/callback');

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('google');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_empty_whitelist_fails_closed(): void
    {
        config()->set('services.google.allowed_emails', []);

        Socialite::shouldReceive('driver->user')->once()->andReturn($this->googleUser());

        $response = $this->get('/auth/google/callback');

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('google');
    }

    public function test_existing_account_requires_an_explicit_link_before_google_sign_in(): void
    {
        $user = User::factory()->create(['email' => 'owner@gmail.com']);
        Socialite::shouldReceive('driver->user')->times(3)->andReturn($this->googleUser());
        Socialite::shouldReceive('driver->redirect')->once()->andReturn(redirect('https://accounts.google.test'));

        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertNull($user->refresh()->google_subject);

        $this->actingAs($user)->get('/auth/google/link')->assertRedirect(route('password.confirm'));
        $this->post('/confirm-password', ['password' => 'password'])->assertRedirect(route('auth.google.link'));
        $this->get('/auth/google/link')->assertRedirect('https://accounts.google.test');
        $this->get('/auth/google/callback')->assertRedirect(route('profile.edit'))->assertSessionHas('status', 'google-account-linked');
        $this->assertSame('123456789', $user->refresh()->google_subject);

        Auth::logout();
        $this->flushSession();

        $this->get('/auth/google/callback')->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_google_login_rejects_missing_or_false_email_verification(): void
    {
        Socialite::shouldReceive('driver->user')->twice()->andReturn(
            $this->googleUser(claims: []),
            $this->googleUser(claims: ['email_verified' => false]),
        );

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('google');
            $this->assertGuest();
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_google_login_rejects_a_different_identity_with_the_same_email(): void
    {
        User::factory()->create(['email' => 'owner@gmail.com', 'google_subject' => '987654321']);
        Socialite::shouldReceive('driver->user')->once()->andReturn($this->googleUser());

        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_disabled_account_cannot_sign_in_with_linked_google_even_if_email_is_allowed(): void
    {
        $user = User::factory()->create([
            'email' => 'owner@gmail.com',
            'google_subject' => '123456789',
            'disabled_at' => now(),
        ]);
        Socialite::shouldReceive('driver->user')->once()->andReturn($this->googleUser());

        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors([
            'google' => 'Akun ini telah dinonaktifkan.',
        ]);
        $this->assertGuest();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'google_subject' => '123456789']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_unhosted_google_email_requires_linking_an_existing_account(): void
    {
        config()->set('services.google.allowed_emails', ['owner@example.com']);
        Socialite::shouldReceive('driver->user')->once()->andReturn($this->googleUser('owner@example.com'));

        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_google_login_routes_share_a_request_limit(): void
    {
        config()->set('services.google.client_id', null);
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->get('/auth/google/redirect')->assertRedirect(route('login'));
            $this->get('/auth/google/callback')->assertRedirect(route('login'));
        }

        $this->get('/auth/google/redirect')->assertStatus(429);
        $this->get('/auth/google/callback')->assertStatus(429);
    }

    private function googleUser(string $email = 'owner@gmail.com', array $claims = ['email_verified' => true]): GoogleUser
    {
        return (new GoogleUser)->setRaw($claims)->map(['id' => '123456789', 'email' => $email, 'name' => 'Owner Reda']);
    }
}
