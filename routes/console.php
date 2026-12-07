<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Database\QueryException;
use App\Services\SiakadInvalidCredentialsException;
use App\Services\SiakadInvalidResponseException;
use App\Services\SiakadService;
use App\Services\SiakadUnavailableException;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('superadmin:create', function (): int {
    $name = trim((string) $this->ask('Nama Superadmin'));
    $username = trim((string) $this->ask('Username Superadmin'));

    if ($username !== '' && DB::table('admin')->where('username', $username)->exists()) {
        $this->error('Username sudah digunakan. Tidak ada akun yang diubah.');

        return Command::FAILURE;
    }

    $emailInput = trim((string) $this->ask('Email Superadmin (opsional)'));
    $email = $emailInput === '' ? null : strtolower($emailInput);
    $password = $this->secret('Password Superadmin (minimal 12 karakter)');
    $passwordConfirmation = $this->secret('Ulangi password Superadmin');

    if (! is_string($password) || $password === '' || ! is_string($passwordConfirmation) || ! hash_equals($password, $passwordConfirmation)) {
        $this->error('Password tidak valid atau konfirmasi tidak cocok. Tidak ada akun yang dibuat.');

        return Command::FAILURE;
    }

    $validator = Validator::make([
        'name' => $name,
        'username' => $username,
        'email' => $email,
        'password' => $password,
    ], [
        'name' => ['required', 'string', 'max:100'],
        'username' => ['required', 'string', 'max:50', 'unique:admin,username'],
        'email' => ['nullable', 'email', 'max:100', 'unique:admin,email'],
        'password' => ['required', 'string', Password::min(12)],
    ]);

    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return Command::FAILURE;
    }

    try {
        $created = DB::transaction(function () use ($name, $username, $email, $password): bool {
            if (DB::table('admin')->where('username', $username)->exists()) {
                return false;
            }

            DB::table('admin')->insert([
                'nama' => $name,
                'username' => $username,
                'password' => Hash::make($password),
                'role' => 'superadmin',
                'is_active' => true,
                'email' => $email,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return true;
        });
    } catch (QueryException $exception) {
        if ((string) $exception->getCode() === '23000') {
            $this->error('Username atau email sudah digunakan. Tidak ada akun yang diubah.');

            return Command::FAILURE;
        }

        throw $exception;
    } finally {
        unset($password, $passwordConfirmation);
    }

    if (! $created) {
        $this->error('Username sudah digunakan. Tidak ada akun yang diubah.');

        return Command::FAILURE;
    }

    $this->info('Akun Superadmin berhasil dibuat.');

    return Command::SUCCESS;
})->purpose('Membuat akun Superadmin secara khusus oleh developer');

Artisan::command('portal:inspect-response', function (SiakadService $siakad): int {
    if (trim((string) config('services.siakad.base_url')) === '') {
        $this->error('PORTAL_BASE_URL belum diisi di file .env.');

        return Command::FAILURE;
    }

    $username = $this->ask('NIM/NIP Portal');
    $password = $this->secret('Password Portal');

    if (! is_string($username) || trim($username) === '' || ! is_string($password) || $password === '') {
        $this->error('Identitas dan password wajib diisi.');

        return Command::FAILURE;
    }

    try {
        $login = $siakad->login(trim($username), $password);
    } catch (SiakadInvalidCredentialsException) {
        $this->error('Kredensial Portal tidak valid.');

        return Command::FAILURE;
    } catch (SiakadUnavailableException $exception) {
        $this->error('Gagal saat menghubungi endpoint login: '.$exception->getMessage());

        return Command::FAILURE;
    } catch (SiakadInvalidResponseException) {
        $this->error('Respons Portal tidak sesuai format.');

        return Command::FAILURE;
    } finally {
        unset($password);
    }

    try {
        $profile = $siakad->profil($login['token']);
    } catch (SiakadInvalidCredentialsException) {
        $this->error('Token Portal ditolak saat mengambil profil.');

        return Command::FAILURE;
    } catch (SiakadUnavailableException $exception) {
        $this->error('Login Portal berhasil, tetapi pengambilan profil gagal: '.$exception->getMessage());

        return Command::FAILURE;
    } catch (SiakadInvalidResponseException) {
        $this->error('Respons profil Portal tidak sesuai format.');

        return Command::FAILURE;
    } finally {
        try {
            $siakad->logout($login['token']);
        } catch (\Throwable) {
            $this->warn('Sesi pemeriksaan Portal mungkin masih aktif; token tidak ditampilkan.');
        }
    }

    $shape = function (mixed $value, ?string $key = null) use (&$shape): mixed {
        if ($key !== null && preg_match('/password|token|secret|authorization/i', $key) === 1) {
            return '[nilai rahasia disembunyikan]';
        }

        if (! is_array($value)) {
            return get_debug_type($value);
        }

        if (array_is_list($value)) {
            return $value === [] ? [] : [$shape($value[0])];
        }

        $result = [];
        foreach ($value as $childKey => $childValue) {
            $result[$childKey] = $shape($childValue, (string) $childKey);
        }

        return $result;
    };

    $this->info('Login berhasil; token dikenali pada '.$login['token_path'].' (nilainya disembunyikan).');
    $this->line('Struktur respons login (nilai rahasia disembunyikan):');
    $this->line(json_encode($login['response_shape'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    $role = data_get($login['response'], 'data.role');

    if (is_string($role)) {
        $this->info('Nilai role akun: '.$role);
    } else {
        $this->warn('Nilai role tidak ditemukan pada data.role.');
    }
    $this->line('Struktur profil Portal (nilai data disembunyikan):');
    $this->line(json_encode($shape($profile), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    return Command::SUCCESS;
})->purpose('Memeriksa struktur respons Portal tanpa menampilkan password atau token');
