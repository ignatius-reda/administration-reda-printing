<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_screen_is_disabled(): void
    {
        foreach (['/register', '/registrasi'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_public_registration_cannot_create_an_account(): void
    {
        $payload = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ];
        foreach (['/register', '/registrasi'] as $url) {
            $this->post($url, $payload)->assertNotFound();
        }
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }
}
