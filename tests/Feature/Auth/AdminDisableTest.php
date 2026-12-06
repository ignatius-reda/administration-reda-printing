<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminDisableTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_disables_only_the_target_and_revokes_stored_credentials(): void
    {
        config()->set('session.driver', 'database');
        $admin = User::factory()->create(['google_subject' => '123456789']);
        $other = User::factory()->create();
        Password::createToken($admin);

        foreach (['target-session' => $admin, 'other-session' => $other] as $id => $user) {
            DB::table('sessions')->insert([
                'id' => $id,
                'user_id' => $user->id,
                'payload' => '',
                'last_activity' => now()->timestamp,
            ]);
        }

        $this->artisan('admin:disable', ['email' => $admin->email])->assertSuccessful();

        $admin->refresh();
        $this->assertNotNull($admin->disabled_at);
        $this->assertNull($admin->remember_token);
        $this->assertSame('123456789', $admin->google_subject);
        $this->assertNull($other->refresh()->disabled_at);
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'other-session']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $admin->email]);
    }

    public function test_disabled_account_cannot_use_an_old_session_cookie_password_or_reset(): void
    {
        $rememberToken = Str::random(60);
        $admin = User::factory()->create(['disabled_at' => now(), 'remember_token' => $rememberToken]);
        $guard = Auth::guard('web');

        $this->withSession([$guard->getName() => $admin->id])->get(route('profile.edit'))->assertRedirect(route('login'));

        $this->flushSession();
        Auth::forgetGuards();
        $recaller = $admin->id.'|'.$rememberToken.'|'.$guard->hashPasswordForCookie($admin->getAuthPassword());
        $this->withCookie($guard->getRecallerName(), $recaller)->get(route('profile.edit'))->assertRedirect(route('login'));

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        Notification::fake();
        $this->post('/forgot-password', ['email' => $admin->email])->assertRedirect();
        Notification::assertNothingSent();
    }
}
