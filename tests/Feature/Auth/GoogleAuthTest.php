<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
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
            'allowed_emails' => ['owner@redaprinting.local'],
        ]);
    }

    public function test_whitelisted_google_user_can_authenticate_and_create_account(): void
    {
        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->shouldReceive('getEmail')->andReturn('Owner@RedaPrinting.local');
        $googleUser->shouldReceive('getName')->andReturn('Owner Reda');
        $googleUser->user = ['email_verified' => true];

        Socialite::shouldReceive('driver->user')->once()->andReturn($googleUser);

        $response = $this->get('/auth/google/callback');

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertDatabaseHas('users', [
            'email' => 'owner@redaprinting.local',
            'name' => 'Owner Reda',
        ]);
    }

    public function test_non_whitelisted_google_user_is_rejected(): void
    {
        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->shouldReceive('getEmail')->andReturn('intruder@gmail.com');
        $googleUser->shouldReceive('getName')->andReturn('Intruder');
        $googleUser->user = ['email_verified' => true];

        Socialite::shouldReceive('driver->user')->once()->andReturn($googleUser);

        $response = $this->get('/auth/google/callback');

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'intruder@gmail.com']);
    }

    public function test_empty_whitelist_fails_closed(): void
    {
        config()->set('services.google.allowed_emails', []);

        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->shouldReceive('getEmail')->andReturn('owner@redaprinting.local');
        $googleUser->shouldReceive('getName')->andReturn('Owner Reda');
        $googleUser->user = ['email_verified' => true];

        Socialite::shouldReceive('driver->user')->once()->andReturn($googleUser);

        $response = $this->get('/auth/google/callback');

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
    }

    public function test_existing_whitelisted_user_can_sign_in_with_google(): void
    {
        $user = User::factory()->create(['email' => 'owner@redaprinting.local']);

        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->shouldReceive('getEmail')->andReturn('owner@redaprinting.local');
        $googleUser->shouldReceive('getName')->andReturn('Ignored Name');
        $googleUser->user = ['email_verified' => true];

        Socialite::shouldReceive('driver->user')->once()->andReturn($googleUser);

        $response = $this->get('/auth/google/callback');

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    }
}
