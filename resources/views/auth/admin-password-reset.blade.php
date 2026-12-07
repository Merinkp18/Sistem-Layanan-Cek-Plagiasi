<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Atur Ulang Password Admin | SILACEK</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <main class="auth-shell">
        <section class="brand-panel" aria-label="SILACEK">
            <div class="brand-copy">
                <div class="brand-lockup">
                    <svg class="brand-mark" viewBox="0 0 52 42" fill="none" aria-hidden="true">
                        <path d="M3 5.5c8.6-2 16.3-.8 23 3.7v29c-6.7-4.5-14.4-5.7-23-3.7v-29Z" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round" />
                        <path d="M49 5.5c-8.6-2-16.3-.8-23 3.7v29c6.7-4.5 14.4-5.7 23-3.7v-29Z" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round" />
                        <path d="M26 9v29" stroke="currentColor" stroke-width="2.4" />
                    </svg>
                    <span>SILACEK</span>
                </div>
                <p class="brand-subtitle">Sistem Informasi Layanan Cek Plagiasi Karya Ilmiah</p>
            </div>
            <div class="campus-caption">
                <img src="{{ asset('images/UINSSC(1).png') }}" alt="Logo UIN Siber Syekh Nurjati Cirebon">
                <span>UIN Siber Syekh Nurjati Cirebon</span>
            </div>
        </section>

        <section class="form-panel">
            <div class="form-content">
                <header class="form-heading">
                    <p class="eyebrow">Keamanan Akun Admin</p>
                    <h1>Atur Ulang Password</h1>
                    <p>Buat password baru untuk akun Admin SILACEK Anda.</p>
                </header>

                @if ($errors->any())
                    <div class="notice notice-error" role="alert">{{ $errors->first() }}</div>
                @endif

                <form method="POST" action="{{ route('admin.password.update') }}" class="login-form">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <div class="field-group">
                        <label for="email">Email akun Admin</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="email" required autofocus>
                        @error('email') <span class="field-error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field-group">
                        <label for="password">Password baru</label>
                        <input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required>
                        @error('password') <span class="field-error">{{ $message }}</span> @enderror
                        <span class="field-hint">Minimal 12 karakter.</span>
                    </div>
                    <div class="field-group">
                        <label for="password_confirmation">Konfirmasi password baru</label>
                        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" required>
                    </div>
                    <button class="submit-button" type="submit">Simpan Password Baru</button>
                </form>

                <p class="register-prompt"><a href="{{ route('login') }}">Kembali ke halaman masuk</a></p>
            </div>
        </section>
    </main>
</body>
</html>
