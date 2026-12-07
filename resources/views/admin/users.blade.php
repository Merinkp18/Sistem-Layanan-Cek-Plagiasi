<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Kelola Pengguna | SILACEK</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-page admin-submissions-body admin-users-body">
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
                <a class="admin-nav-link is-active" href="{{ route('admin.users.index') }}" aria-current="page"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="7" cy="7" r="2.5" stroke="currentColor" stroke-width="1.4"/><path d="M2.5 16c.3-2.5 1.8-3.8 4.5-3.8 1.5 0 2.6.4 3.4 1.2M13 5.5a2.2 2.2 0 1 1 0 4.4M12.5 13c2.7 0 4.2 1 4.5 3" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg><span>Kelola pengguna</span><span class="admin-nav-count">{{ $pendingRegistrations }}</span></a>
                <a class="admin-nav-link" href="{{ route('admin.email.index') }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="2.5" y="4" width="15" height="12" rx="1.5" stroke="currentColor" stroke-width="1.4"/><path d="m3.5 5 6.5 5 6.5-5" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/></svg><span>Konfigurasi Email</span></a>
            </nav>

            <form class="admin-logout" method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M8 3H4v14h4M11 6l4 4-4 4M6 10h9" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>Keluar</button>
            </form>
        </aside>

        <main class="admin-content">
            @include('admin.partials.topbar', ['adminName' => $adminName])

            <div class="admin-main admin-submissions-page admin-users-page">
                <header class="admin-page-heading">
                    <div><h1>Kelola Pengguna</h1><p>Periksa data registrasi dan setujui akun staff agar dapat mengakses sistem SILACEK.</p></div>
                </header>

                @if (session('status'))
                    <div class="admin-users-notice" role="status">{{ session('status') }}</div>
                @endif
                @if (session('approval_error'))
                    <div class="admin-users-notice is-error" role="alert">{{ session('approval_error') }}</div>
                @endif
                @if (session('approval_warning'))
                    <div class="admin-users-notice is-error" role="alert">{{ session('approval_warning') }}</div>
                @endif

                <nav class="admin-users-tabs" aria-label="Bagian Kelola Pengguna">
                    <a href="{{ route('admin.users.index', ['tab' => 'approval']) }}" @if ($activeTab === 'approval') aria-current="page" @endif>
                        Persetujuan Akun <span>{{ number_format($pendingRegistrations) }}</span>
                    </a>
                    <a href="{{ route('admin.users.index', ['tab' => 'staff']) }}" @if ($activeTab === 'staff') aria-current="page" @endif>
                        Manajemen Akun Staf
                    </a>
                </nav>

                @if ($activeTab === 'approval')
                <section class="admin-submissions-card admin-users-card" aria-labelledby="admin-users-table-title">
                    <header class="admin-submissions-heading">
                        <div><h2 id="admin-users-table-title">Akun Menunggu Persetujuan</h2><p>Periksa pendaftaran staf yang memerlukan persetujuan admin.</p></div>
                        <span>{{ number_format($registrations->total()) }} akun</span>
                    </header>

                    @if ($registrations->isEmpty())
                        <p class="admin-users-empty">Tidak ada pendaftaran akun staf yang menunggu persetujuan.</p>
                    @else
                        <div class="admin-submissions-scroll">
                            <table class="admin-submissions-table admin-users-table">
                                <thead>
                                    <tr>
                                        <th scope="col">No.</th>
                                        <th scope="col">Nama Lengkap</th>
                                        <th scope="col">NIP</th>
                                        <th scope="col">Email</th>
                                        <th scope="col">No. HP</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($registrations as $registration)
                                        <tr>
                                            <td>{{ $registrations->firstItem() + $loop->index }}</td>
                                            <td><strong>{{ $registration->nama_lengkap }}</strong></td>
                                            <td>{{ $registration->nip }}</td>
                                            <td>{{ $registration->email }}</td>
                                            <td>{{ $registration->no_hp }}</td>
                                            <td><span class="admin-user-status status-pending">Menunggu Persetujuan</span></td>
                                            <td><div class="admin-user-pending-actions"><a class="admin-user-approve" href="#admin-user-approval-{{ $registration->id_registrasi }}">Setujui</a><a class="admin-user-reject" href="#admin-user-rejection-{{ $registration->id_registrasi }}">Tolak</a></div></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @include('admin.partials.table-pagination', ['paginator' => $registrations, 'label' => 'Halaman daftar akun'])
                    @endif
                </section>
                @else
                    <section class="admin-submissions-card admin-users-card" aria-labelledby="admin-staff-accounts-title">
                        <header class="admin-submissions-heading">
                            <div><h2 id="admin-staff-accounts-title">Manajemen Akun Staf</h2><p>Atur akses akun staf yang telah disetujui. Password tidak ditampilkan kepada admin.</p></div>
                            <span>{{ number_format($staffAccounts->total()) }} akun</span>
                        </header>
                        @if ($staffAccounts->isEmpty())
                            <p class="admin-users-empty">Belum ada akun staf yang disetujui.</p>
                        @else
                            <div class="admin-submissions-scroll">
                                <table class="admin-submissions-table admin-users-table">
                                    <thead>
                                        <tr><th scope="col">No.</th><th scope="col">Nama Lengkap</th><th scope="col">NIP</th><th scope="col">Email</th><th scope="col">Status Akun</th><th scope="col">Aksi</th></tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($staffAccounts as $staff)
                                            <tr>
                                                <td>{{ $staffAccounts->firstItem() + $loop->index }}</td>
                                                <td><strong>{{ $staff->nama_lengkap }}</strong></td>
                                                <td>{{ $staff->nip }}</td>
                                                <td>{{ $staff->email }}</td>
                                                <td><span class="admin-user-status status-approved">Aktif</span></td>
                                                <td>
                                                    <div class="admin-user-pending-actions">
                                                        <form method="POST" action="{{ route('admin.users.notification', $staff->id_registrasi) }}">
                                                            @csrf
                                                            <button type="submit" class="admin-user-cancel admin-user-resend-approval">Kirim Ulang Email</button>
                                                        </form>
                                                        <a class="admin-user-reset" href="#admin-user-password-reset-{{ $staff->id_registrasi }}">Reset Password</a>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @include('admin.partials.users-pagination', ['paginator' => $staffAccounts, 'label' => 'Halaman akun staf'])
                        @endif
                    </section>
                @endif
            </div>
        </main>
    </div>

    @foreach (($registrations ?? collect()) as $registration)
        <div class="admin-user-approval-modal" id="admin-user-approval-{{ $registration->id_registrasi }}" role="dialog" aria-modal="true" aria-labelledby="admin-user-modal-title-{{ $registration->id_registrasi }}" tabindex="-1">
            <section class="admin-user-approval-panel">
                <header>
                    <span class="admin-user-modal-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 3 20 6v5c0 5-3.4 8.2-8 10-4.6-1.8-8-5-8-10V6l8-3Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="m8.5 12 2.2 2.2 4.8-4.8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                    <div><h2 id="admin-user-modal-title-{{ $registration->id_registrasi }}">Setujui Akun Staff</h2><p>Persetujuan memberikan akses kepada staff untuk menggunakan sistem SILACEK.</p></div>
                    <a class="admin-user-modal-close" href="#admin-users-table-title" aria-label="Tutup dialog">&times;</a>
                </header>
                <dl class="admin-user-modal-details">
                    <div><dt>Nama Lengkap</dt><dd>{{ $registration->nama_lengkap }}</dd></div>
                    <div><dt>NIP</dt><dd>{{ $registration->nip }}</dd></div>
                    <div><dt>Email</dt><dd>{{ $registration->email }}</dd></div>
                    <div><dt>No. HP</dt><dd>{{ $registration->no_hp }}</dd></div>
                </dl>
                <footer>
                    <a class="admin-user-cancel" href="#admin-users-table-title">Batal</a>
                    <form method="POST" action="{{ route('admin.users.approve', $registration->id_registrasi) }}">
                        @csrf
                        <button type="submit" class="admin-user-approve">Setujui</button>
                    </form>
                </footer>
            </section>
        </div>
        <div class="admin-user-approval-modal" id="admin-user-rejection-{{ $registration->id_registrasi }}" role="dialog" aria-modal="true" aria-labelledby="admin-user-rejection-title-{{ $registration->id_registrasi }}" tabindex="-1">
            <section class="admin-user-approval-panel">
                <header>
                    <span class="admin-user-modal-icon is-rejection" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.6"/><path d="m9 9 6 6m0-6-6 6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></span>
                    <div><h2 id="admin-user-rejection-title-{{ $registration->id_registrasi }}">Tolak Pendaftaran Staf</h2><p>Masukkan alasan yang akan disampaikan kepada pendaftar.</p></div>
                    <a class="admin-user-modal-close" href="#admin-users-table-title" aria-label="Tutup dialog">&times;</a>
                </header>
                <dl class="admin-user-modal-details">
                    <div><dt>Nama Lengkap</dt><dd>{{ $registration->nama_lengkap }}</dd></div>
                    <div><dt>Email</dt><dd>{{ $registration->email }}</dd></div>
                </dl>
                <form method="POST" action="{{ route('admin.users.reject', $registration->id_registrasi) }}" class="admin-user-rejection-form">
                    @csrf
                    <label for="rejection-reason-{{ $registration->id_registrasi }}">Alasan penolakan <span>(wajib)</span></label>
                    <textarea id="rejection-reason-{{ $registration->id_registrasi }}" name="alasan_penolakan" rows="3" maxlength="2000" required>{{ old('alasan_penolakan') }}</textarea>
                    @error('alasan_penolakan')<small class="admin-detail-error">{{ $message }}</small>@enderror
                    <footer><a class="admin-user-cancel" href="#admin-users-table-title">Batal</a><button type="submit" class="admin-user-reject-button">Tolak Pendaftaran</button></footer>
                </form>
            </section>
        </div>
    @endforeach

    @foreach (($staffAccounts ?? collect()) as $staff)
        <div class="admin-user-approval-modal" id="admin-user-password-reset-{{ $staff->id_registrasi }}" role="dialog" aria-modal="true" aria-labelledby="admin-user-password-reset-title-{{ $staff->id_registrasi }}" tabindex="-1">
            <section class="admin-user-approval-panel">
                <header>
                    <span class="admin-user-modal-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><rect x="4" y="10" width="16" height="11" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M8 10V7a4 4 0 1 1 8 0v3m-4 4v3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></span>
                    <div><h2 id="admin-user-password-reset-title-{{ $staff->id_registrasi }}">Kirim Tautan Reset Password</h2><p>Staf akan menerima tautan sekali pakai yang berlaku selama 60 menit untuk membuat password baru.</p></div>
                    <a class="admin-user-modal-close" href="#admin-staff-accounts-title" aria-label="Tutup dialog">&times;</a>
                </header>
                <dl class="admin-user-modal-details">
                    <div><dt>Nama Lengkap</dt><dd>{{ $staff->nama_lengkap }}</dd></div>
                    <div><dt>NIP</dt><dd>{{ $staff->nip }}</dd></div>
                    <div><dt>Email tujuan</dt><dd>{{ $staff->email }}</dd></div>
                </dl>
                <footer>
                    <a class="admin-user-cancel" href="#admin-staff-accounts-title">Batal</a>
                    <form method="POST" action="{{ route('admin.users.password-reset', $staff->id_registrasi) }}">
                        @csrf
                        <button type="submit" class="admin-user-approve">Kirim Reset Password</button>
                    </form>
                </footer>
            </section>
        </div>
    @endforeach
</body>
</html>
