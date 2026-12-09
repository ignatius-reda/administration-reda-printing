<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class GoogleAuthController extends Controller
{
    public function redirect(Request $request): SymfonyRedirectResponse
    {
        $linkUser = $request->user();
        $popup = $request->query('popup');
        $popup = ! $linkUser && is_string($popup) && preg_match('/\A[a-f0-9]{32}\z/', $popup) ? $popup : null;

        if (! $this->isConfigured()) {
            return redirect()
                ->route($linkUser ? 'profile.edit' : 'login', $popup ? ['popup' => $popup] : [])
                ->withErrors(['google' => 'Login Google belum dikonfigurasi.']);
        }

        $request->session()->put([
            'auth.google_link_user' => $linkUser?->id,
            'auth.google_popup' => $popup,
        ]);

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse|Response
    {
        $linkUser = $request->user();
        $popup = $request->session()->pull('auth.google_popup');
        $back = redirect()->route($linkUser ? 'profile.edit' : 'login', ! $linkUser && $popup ? ['popup' => $popup] : []);
        if ($request->session()->pull('auth.google_link_user') !== $linkUser?->id) {
            return $back;
        }

        if (! $this->isConfigured()) {
            return $back->withErrors(['google' => 'Login Google belum dikonfigurasi.']);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable) {
            return $back->withErrors(['google' => 'Gagal memverifikasi akun Google. Silakan coba lagi.']);
        }

        $email = strtolower(trim((string) $googleUser->getEmail()));
        $subject = (string) $googleUser->getId();
        $claims = $googleUser instanceof GoogleUser ? $googleUser->getRaw() : [];

        if ($subject === '' || $email === '' || ($claims['email_verified'] ?? null) !== true) {
            return $back->withErrors(['google' => 'Identitas atau email Google belum terverifikasi.']);
        }

        /** @var list<string> $allowedEmails */
        $allowedEmails = config('services.google.allowed_emails', []);
        if (! in_array($email, $allowedEmails, true)) {
            return $back->withErrors(['google' => 'Email Google ini tidak terdaftar untuk mengakses sistem.']);
        }

        if ($linkUser) {
            return $this->linkAccount($linkUser, $email, $subject);
        }

        $user = User::query()->where('google_subject', $subject)->first();

        // For new accounts, trust email ownership only when Google hosts the address.
        if (! $user && (str_ends_with($email, '@gmail.com') || filled($claims['hd'] ?? null))
            && ! User::query()->where('email', $email)->exists()) {
            try {
                $user = User::query()->forceCreate([
                    'name' => $googleUser->getName() ?: $email,
                    'email' => $email,
                    'password' => Str::random(40),
                    'email_verified_at' => now(),
                    'google_subject' => $subject,
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                $user = User::query()->useWritePdo()->where('google_subject', $subject)->first();
                if ($user === null) {
                    $databaseError = $exception->errorInfo ?? [];
                    preg_match("/for key '([A-Za-z0-9_.-]+)'\s*$/i", (string) ($databaseError[2] ?? ''), $index);
                    Log::warning('Google account creation conflicted with a database unique index.', [
                        'sqlstate' => $databaseError[0] ?? null,
                        'driver_code' => $databaseError[1] ?? null,
                        'index' => $index[1] ?? null,
                    ]);

                    return $back->withErrors([
                        'google' => 'Akun Google gagal dibuat karena bentrok data. Hubungi pengelola aplikasi.',
                    ]);
                }
            }
        }

        if ($user?->disabled_at !== null) {
            return $back->withErrors(['google' => 'Akun ini telah dinonaktifkan.']);
        }

        if ($user?->google_subject !== $subject) {
            return $back->withErrors([
                'google' => 'Akun Google belum tertaut. Masuk dengan password, lalu tautkan akun dari Pengaturan Profil.',
            ]);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        $redirect = redirect()->intended(route('dashboard', absolute: false));
        if (! $popup) {
            return $redirect;
        }

        return response()->view('auth.google-popup', [
            'channel' => 'reda-google-'.$popup,
            'destination' => $redirect->getTargetUrl(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function linkAccount(User $user, string $email, string $subject): RedirectResponse
    {
        if (strtolower(trim($user->email)) !== $email) {
            return redirect()->route('profile.edit')->withErrors([
                'google' => 'Email Google harus sama dengan email akun di Pengaturan Profil.',
            ]);
        }

        try {
            User::query()->whereKey($user->id)->where('email', $user->email)->whereNull('google_subject')->whereNull('disabled_at')->update([
                'google_subject' => $subject,
                'email_verified_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return redirect()->route('profile.edit')->withErrors(['google' => 'Akun Google sudah tertaut ke akun lain.']);
        }

        if ($user->refresh()->google_subject !== $subject) {
            return redirect()->route('profile.edit')->withErrors(['google' => 'Akun ini sudah tertaut ke identitas Google lain.']);
        }

        return redirect()->route('profile.edit')->with('status', 'google-account-linked');
    }

    private function isConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'));
    }
}
