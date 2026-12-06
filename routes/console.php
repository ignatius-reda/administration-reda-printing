<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('admin:disable {email : Alamat email admin}', function (string $email): int {
    $disabled = DB::transaction(function () use ($email): bool {
        $user = User::query()->where('email', trim($email))->lockForUpdate()->first();
        if ($user === null) {
            return false;
        }

        $user->forceFill(['disabled_at' => $user->disabled_at ?? now(), 'remember_token' => null])->save();
        Password::deleteToken($user);

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user->id)->delete();
        }

        return true;
    });

    if (! $disabled) {
        $this->error('Akun admin tidak ditemukan.');

        return 1;
    }

    $this->info('Akses admin sudah dicabut. Riwayat akun tetap tersimpan.');

    return 0;
})->purpose('Nonaktifkan akun admin dan cabut aksesnya');
