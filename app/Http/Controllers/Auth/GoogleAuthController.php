<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class GoogleAuthController extends Controller
{
    public function redirect(): SymfonyRedirectResponse
    {
        if (! $this->isConfigured()) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Login Google belum dikonfigurasi.']);
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! $this->isConfigured()) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Login Google belum dikonfigurasi.']);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Gagal memverifikasi akun Google. Silakan coba lagi.']);
        }

        $email = strtolower(trim((string) $googleUser->getEmail()));
        $rawUser = property_exists($googleUser, 'user') && is_array($googleUser->user) ? $googleUser->user : [];
        $emailVerified = $rawUser['email_verified'] ?? true;

        if ($email === '' || $emailVerified === false) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Akun Google tidak memiliki email terverifikasi.']);
        }

        /** @var list<string> $allowedEmails */
        $allowedEmails = config('services.google.allowed_emails', []);
        if ($allowedEmails === [] || ! in_array($email, $allowedEmails, true)) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Email Google ini tidak terdaftar untuk mengakses sistem.']);
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $user = User::create([
                'name' => $googleUser->getName() ?: $email,
                'email' => $email,
                'password' => Hash::make(Str::random(40)),
                'email_verified_at' => now(),
            ]);
        } elseif (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function isConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'));
    }
}
