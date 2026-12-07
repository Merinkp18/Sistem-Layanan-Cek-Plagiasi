<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Konfigurasi Email | SILACEK</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-page admin-submissions-body admin-email-body">
    <div class="admin-shell">
        <aside class="admin-sidebar" id="admin-sidebar">
            <a class="admin-brand" href="{{ route('dashboard') }}">
                <span class="admin-brand-name">SILACEK</span>
                <span class="admin-brand-caption">Pusat Pengecekan Akademik</span>
            </a>
            <x-sidebar-toggle target="admin-sidebar" />
            <p class="admin-nav-label">Ruang Admin</p>
            <nav class="admin-nav" aria-label="Navigasi admin">
                <a class="admin-nav-link" href="{{ route('dashboard') }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="2.5" y="2.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.4"/><rect x="11.5" y="2.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.4"/><rect x="2.5" y="11.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.4"/><rect x="11.5" y="11.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.4"/></svg><span>Dashboard</span></a>
                <a class="admin-nav-link" href="{{ route('admin.submissions.index') }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 2.5h7l3 3v12H5v-15Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M12 2.5v3h3M7.5 9h5M7.5 12h5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg><span>Pengajuan</span><span class="admin-nav-count">{{ $pendingSubmissions }}</span></a>
                <a class="admin-nav-link" href="{{ route('admin.results.index') }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 5.5h5l1.5 2H17v9H3v-11Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M7 11h6" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg><span>Arsip hasil</span></a>
                <a class="admin-nav-link" href="{{ route('admin.reports.index') }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 16.5V10m7 6.5V4m7 12.5V7" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg><span>Laporan</span></a>
                <a class="admin-nav-link" href="{{ route('admin.users.index') }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="7" cy="7" r="2.5" stroke="currentColor" stroke-width="1.4"/><path d="M2.5 16c.3-2.5 1.8-3.8 4.5-3.8 1.5 0 2.6.4 3.4 1.2M13 5.5a2.2 2.2 0 1 1 0 4.4M12.5 13c2.7 0 4.2 1 4.5 3" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg><span>Kelola pengguna</span><span class="admin-nav-count">{{ $pendingRegistrations }}</span></a>
                <a class="admin-nav-link is-active" href="{{ route('admin.email.index') }}" aria-current="page"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="2.5" y="4" width="15" height="12" rx="1.5" stroke="currentColor" stroke-width="1.4"/><path d="m3.5 5 6.5 5 6.5-5" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/></svg><span>Konfigurasi Email</span></a>
            </nav>
            <form class="admin-logout" method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M8 3H4v14h4M11 6l4 4-4 4M6 10h9" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>Keluar</button>
            </form>
        </aside>

        <main class="admin-content">
            @include('admin.partials.topbar', ['adminName' => $adminName])
            <div class="admin-main admin-email-main">
                <header class="admin-page-heading admin-email-heading">
                    <span class="admin-email-heading-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="m4 6 8 6 8-6" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg></span>
                    <div><h1>Konfigurasi Email</h1><p>Atur pengiriman email dan template pesan otomatis SILACEK.</p></div>
                </header>

                @if (session('status'))<div class="admin-email-notice" role="status">{{ session('status') }}</div>@endif
                @if (session('email_warning'))<div class="admin-email-notice is-warning" role="status">{{ session('email_warning') }}</div>@endif
                @if (session('email_test_status'))<div class="admin-email-notice" role="status">{{ session('email_test_status') }}</div>@endif
                @if (session('email_test_error'))<div class="admin-email-notice is-error" role="alert">{{ session('email_test_error') }}</div>@endif

                <section class="admin-email-card admin-email-test-card" aria-labelledby="email-test-title">
                    <header class="admin-email-card-heading">
                        <span class="admin-email-card-icon is-teal" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="m3 11 18-8-7 18-3-7-8-3Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="m11 14 5-6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg></span>
                        <div><h2 id="email-test-title">Tes Pengiriman Email</h2><p>Pastikan konfigurasi SMTP dapat mengirim email dengan benar.</p></div>
                    </header>
                    <form class="admin-email-test-form" method="POST" action="{{ route('admin.email.test') }}">
                        @csrf
                        <label for="email-test-recipient">Email Penerima</label>
                        <div><input id="email-test-recipient" name="recipient" type="email" value="{{ old('recipient') }}" placeholder="Masukkan alamat email tujuan" required>
                            <button class="admin-email-primary-button" type="submit"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m2 9 16-7-6 16-3-6-7-3Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="m9 12 4-5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>Kirim Email Tes</button>
                        </div>
                        @error('recipient')<small class="admin-email-error">{{ $message }}</small>@enderror
                    </form>
                </section>

                <section class="admin-email-card" aria-labelledby="smtp-settings-title">
                    <header class="admin-email-card-heading">
                        <span class="admin-email-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 3 14 5l3-.2.7 2.9L20 10l-1.3 2.7.5 3-2.9.9L14 19l-2-.9L9 19l-1.8-2.4-3-.9.5-3L3.5 10 5.3 7.7 6 4.8 9 5l3-2Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><circle cx="11.8" cy="10.8" r="2.7" stroke="currentColor" stroke-width="1.6"/></svg></span>
                        <div><h2 id="smtp-settings-title">Konfigurasi SMTP Email</h2><p>Pengaturan server dan identitas pengirim email SILACEK.</p></div>
                    </header>
                    <form method="POST" action="{{ route('admin.email.smtp') }}" class="admin-email-smtp-form">
                        @csrf
                        <label><span>SMTP Host</span><input name="smtp_host" type="text" value="{{ old('smtp_host', $settings['host']) }}" placeholder="smtp.gmail.com" required>@error('smtp_host')<small class="admin-email-error">{{ $message }}</small>@enderror</label>
                        <label><span>SMTP Port</span><input name="smtp_port" type="number" min="1" max="65535" value="{{ old('smtp_port', $settings['port']) }}" required>@error('smtp_port')<small class="admin-email-error">{{ $message }}</small>@enderror</label>
                        <label><span>SMTP Encryption</span><select name="smtp_encryption" required><option value="tls" @selected(old('smtp_encryption', $settings['encryption']) === 'tls')>TLS</option><option value="ssl" @selected(old('smtp_encryption', $settings['encryption']) === 'ssl')>SSL</option><option value="none" @selected(old('smtp_encryption', $settings['encryption']) === 'none')>None</option></select>@error('smtp_encryption')<small class="admin-email-error">{{ $message }}</small>@enderror</label>
                        <label><span>SMTP Username</span><input name="smtp_username" type="text" value="{{ old('smtp_username', $settings['username']) }}" autocomplete="username">@error('smtp_username')<small class="admin-email-error">{{ $message }}</small>@enderror</label>
                        <label><span>SMTP Password</span><div class="admin-email-password"><input id="smtp_password" name="smtp_password" type="password" value="" autocomplete="new-password" placeholder="{{ $settings['has_password'] ? '••••••••••' : 'Masukkan password SMTP' }}"><button type="button" data-password-toggle="smtp_password" aria-label="Tampilkan password" hidden>Lihat</button></div>@error('smtp_password')<small class="admin-email-error">{{ $message }}</small>@enderror</label>
                        <label><span>From Address (Sender)</span><input name="from_address" type="email" value="{{ old('from_address', $settings['from_address']) }}" required>@error('from_address')<small class="admin-email-error">{{ $message }}</small>@enderror</label>
                        <label class="admin-email-full"><span>From Name</span><input name="from_name" type="text" value="{{ old('from_name', $settings['from_name']) }}" required>@error('from_name')<small class="admin-email-error">{{ $message }}</small>@enderror</label>
                        <div class="admin-email-form-actions"><button class="admin-email-primary-button" type="submit"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 3h12l2 2v12H3V3Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M6 3v5h8V3M6 17v-6h8v6" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/></svg>Simpan Pengaturan</button></div>
                    </form>
                </section>

                <section class="admin-email-card admin-email-templates-card" aria-labelledby="email-templates-title">
                    <header class="admin-email-card-heading">
                        <span class="admin-email-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M5 3h10l4 4v14H5V3Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M15 3v5h4M8 12h8M8 16h8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg></span>
                        <div><h2 id="email-templates-title">Template Email</h2><p>Atur isi pesan email otomatis yang dikirim oleh SILACEK.</p></div>
                    </header>
                    <div class="admin-email-template-list">
                        @foreach ($templates as $template)
                            <article class="admin-email-template-row">
                                <span class="admin-email-template-icon" aria-hidden="true">✉</span>
                                <div><strong>{{ $template['name'] }}</strong><small>{{ $template['description'] }}</small></div>
                                <button class="admin-email-edit-button" type="button" data-email-template-open="email-template-{{ $template['key'] }}">Edit</button>
                            </article>
                        @endforeach
                    </div>
                </section>

                <section class="admin-email-card" aria-labelledby="email-failures-title">
                    <header class="admin-email-card-heading">
                        <span class="admin-email-card-icon is-teal" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.6"/><path d="M12 7v6m0 4h.01" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span>
                        <div><h2 id="email-failures-title">Email Gagal</h2><p>Pengiriman yang gagal setelah percobaan ulang queue terakhir.</p></div>
                    </header>
                    @forelse ($failedEmails as $failedEmail)
                        <article class="admin-email-template-row">
                            <span class="admin-email-template-icon is-error" aria-hidden="true">!</span>
                            <div>
                                <strong>{{ $templates[$failedEmail->template_key]['name'] ?? 'Email otomatis' }} &middot; {{ $failedEmail->recipient }}</strong>
                                <small>{{ $failedEmail->updated_at }} &mdash; {{ $failedEmail->failure_message }}</small>
                            </div>
                        </article>
                    @empty
                        <article class="admin-email-template-row"><span class="admin-email-template-icon" aria-hidden="true">&check;</span><div><strong>Belum ada email gagal yang tercatat.</strong></div></article>
                    @endforelse
                </section>
            </div>
        </main>
    </div>

    @foreach ($templates as $template)
        <dialog class="admin-email-modal" id="email-template-{{ $template['key'] }}" aria-labelledby="email-template-title-{{ $template['key'] }}" data-email-template-modal @if (session('editing_template') === $template['key']) open @endif>
            <form method="POST" action="{{ route('admin.email.template', $template['key']) }}" class="admin-email-template-form">
                @csrf
                <header class="admin-email-modal-header">
                    <div><span class="admin-email-modal-kicker">Edit Template Email</span><h2 id="email-template-title-{{ $template['key'] }}">{{ $template['name'] }}</h2></div>
                    <button class="admin-email-modal-close" type="button" aria-label="Tutup" data-email-template-close>&times;</button>
                </header>
                <label><span>Subjek Email</span><input type="text" name="subject" maxlength="255" value="{{ session('editing_template') === $template['key'] ? old('subject', $template['subject']) : $template['subject'] }}" required></label>
                @error('subject') @if (session('editing_template') === $template['key'])<small class="admin-email-error">{{ $message }}</small>@endif @enderror
                <label><span>Isi Pesan</span><textarea name="body" rows="8" required>{{ session('editing_template') === $template['key'] ? old('body', $template['editor_body']) : $template['editor_body'] }}</textarea></label>
                @error('body') @if (session('editing_template') === $template['key'])<small class="admin-email-error">{{ $message }}</small>@endif @enderror
                @error('template_body') @if (session('editing_template') === $template['key'])<small class="admin-email-error">{{ $message }}</small>@endif @enderror
                <footer><button class="admin-email-secondary-button" type="button" data-email-template-close>Batal</button><button class="admin-email-primary-button" type="submit">Simpan Perubahan</button></footer>
            </form>
        </dialog>
    @endforeach
</body>
</html>
