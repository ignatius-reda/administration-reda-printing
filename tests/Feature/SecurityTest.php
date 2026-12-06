<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RedaPrintingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_operational_routes_require_login_and_accept_any_existing_account(): void
    {
        $this->seed(RedaPrintingSeeder::class);
        $user = User::factory()->create();
        foreach (['/dashboard', '/jobs', '/spk', '/invoices', '/finance', '/calculator'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        $this->post('/finance/masters/account', ['name' => 'Unauthorized'])->assertRedirect('/login');
        $this->assertDatabaseMissing('finance_accounts', ['name' => 'Unauthorized']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/calculator');
        $this->assertAuthenticatedAs($user);
        foreach (['/dashboard', '/jobs', '/spk', '/invoices', '/finance', '/calculator'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post('/finance/masters/account', ['name' => 'Authorized'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('finance_accounts', ['name' => 'Authorized']);

        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^(dashboard|jobs|spk|invoices|finance|calculator)(/|$)#', $route->uri())) {
                $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
            }
        }
    }

    public function test_seeder_requires_an_environment_password_and_does_not_reset_existing_accounts(): void
    {
        config(['security.admin_password' => null]);
        $this->seed(RedaPrintingSeeder::class);
        $this->assertDatabaseCount('users', 0);

        config(['security.admin_email' => 'bootstrap@example.test', 'security.admin_password' => 'unique-bootstrap-password']);
        $this->seed(RedaPrintingSeeder::class);
        $user = User::where('email', 'bootstrap@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('unique-bootstrap-password', $user->password));

        config(['security.admin_password' => 'another-password']);
        $this->seed(RedaPrintingSeeder::class);
        $this->assertTrue(Hash::check('unique-bootstrap-password', $user->fresh()->password));
    }

    public function test_sensitive_auth_endpoints_limit_repeated_requests(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['email' => "attempt{$i}@example.test", 'password' => 'invalid'])->assertRedirect();
        }
        $this->post('/login', ['email' => 'other@example.test', 'password' => 'invalid'])->assertStatus(429);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => "missing{$i}@example.test"])->assertRedirect();
            $this->post('/reset-password', ['email' => 'missing@example.test', 'token' => 'invalid', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertRedirect();
        }
        $this->post('/forgot-password', ['email' => 'missing@example.test'])->assertStatus(429);
        $this->post('/reset-password', [])->assertStatus(429);

        $this->actingAs(User::factory()->create());
        for ($i = 0; $i < 5; $i++) {
            $this->post('/confirm-password', ['password' => 'invalid'])->assertSessionHasErrors('password');
        }
        $this->post('/confirm-password', ['password' => 'invalid'])->assertStatus(429);
    }

    public function test_security_headers_include_a_fresh_nonce_on_inline_scripts(): void
    {
        $this->withoutVite();
        $response = $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $policy = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        preg_match("/'nonce-([^']+)'/", $policy, $matches);
        $this->assertNotEmpty($matches[1] ?? null);
        preg_match_all('/<script\b([^>]*)>/i', $response->getContent(), $scripts);
        $this->assertNotEmpty($scripts[1]);
        foreach ($scripts[1] as $attributes) {
            $this->assertStringContainsString('nonce="'.$matches[1].'"', $attributes);
        }
        $next = $this->get('/login');
        $this->assertStringNotContainsString($matches[1], $next->headers->get('Content-Security-Policy'));
    }

    public function test_local_csp_allows_only_the_active_vite_origin_and_socket(): void
    {
        $hotFile = tempnam(sys_get_temp_dir(), 'reda-vite-');
        file_put_contents($hotFile, 'http://127.0.0.1:5173');
        $vite = Vite::getFacadeRoot();
        $previousHotFile = $vite->hotFile();
        $vite->useHotFile($hotFile);
        $this->app->detectEnvironment(fn () => 'local');

        try {
            $response = $this->get('/login')->assertOk();
            $policy = $response->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("connect-src 'self' http://127.0.0.1:5173 ws://127.0.0.1:5173", $policy);
            $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
            $this->assertStringContainsString('http://127.0.0.1:5173/@vite/client', $response->getContent());
        } finally {
            $vite->useHotFile($previousHotFile);
            $this->app->detectEnvironment(fn () => 'testing');
            unlink($hotFile);
        }
    }
}
