<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Cek Pengajuan | SILACEK</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-page admin-submissions-body">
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
                <a class="admin-nav-link is-active" href="{{ route('admin.submissions.index') }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 2.5h7l3 3v12H5v-15Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M12 2.5v3h3M7.5 9h5M7.5 12h5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg><span>Pengajuan</span><span class="admin-nav-count">{{ $pendingSubmissions }}</span></a>
                <a class="admin-nav-link" href="{{ route('admin.results.index') }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 5.5h5l1.5 2H17v9H3v-11Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M7 11h6" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg><span>Arsip hasil</span></a>
                <a class="admin-nav-link" href="{{ route('admin.reports.index') }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 16.5V10m7 6.5V4m7 12.5V7" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg><span>Laporan</span></a>
                <a class="admin-nav-link" href="{{ route('admin.users.index') }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="7" cy="7" r="2.5" stroke="currentColor" stroke-width="1.4"/><path d="M2.5 16c.3-2.5 1.8-3.8 4.5-3.8 1.5 0 2.6.4 3.4 1.2M13 5.5a2.2 2.2 0 1 1 0 4.4M12.5 13c2.7 0 4.2 1 4.5 3" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg><span>Kelola pengguna</span><span class="admin-nav-count">{{ $pendingRegistrations }}</span></a>
                <a class="admin-nav-link" href="{{ route('admin.email.index') }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="2.5" y="4" width="15" height="12" rx="1.5" stroke="currentColor" stroke-width="1.4"/><path d="m3.5 5 6.5 5 6.5-5" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/></svg><span>Konfigurasi Email</span></a>
            </nav>

            <form class="admin-logout" method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M8 3H4v14h4M11 6l4 4-4 4M6 10h9" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>Keluar</button>
            </form>
        </aside>

        <main class="admin-content">
            @include('admin.partials.topbar', ['adminName' => $adminName])

            <div class="admin-main admin-submissions-page">
                <header class="admin-page-heading">
                    <div><h1>Pengajuan</h1><p>Kelola antrean dan pantau status pengecekan karya ilmiah.</p></div>
                    <span class="admin-submissions-date">
                        @if ($dateRangeStart && $dateRangeEnd)
                            @if ($dateRangeStart->isSameDay($dateRangeEnd))
                                {{ $dateRangeStart->locale('id')->translatedFormat('d F Y') }}
                            @elseif ($dateRangeStart->isSameMonth($dateRangeEnd))
                                {{ $dateRangeStart->format('d') }}–{{ $dateRangeEnd->locale('id')->translatedFormat('d F Y') }}
                            @else
                                {{ $dateRangeStart->locale('id')->translatedFormat('d M') }}–{{ $dateRangeEnd->locale('id')->translatedFormat('d M Y') }}
                            @endif
                        @else
                            Belum ada tanggal pengajuan
                        @endif
                    </span>
                </header>

                
                <section class="admin-submission-metrics" aria-label="Ringkasan status pengajuan">
                    <article class="admin-submission-metric">
                        <span class="admin-submission-metric-icon metric-icon-blue" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><path d="M5 2.5h7l3 3v12H5v-15Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M12 2.5v3h3M7.5 9h5M7.5 12h5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg></span>
                        <span><small>Total</small><strong>{{ number_format($totalSubmissions) }}</strong><small>pengajuan</small></span>
                    </article>
                    <article class="admin-submission-metric">
                        <span class="admin-submission-metric-icon metric-icon-amber" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="7" stroke="currentColor" stroke-width="1.4"/><path d="M10 6v4l2.5 1.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                        <span><small>Menunggu</small><strong>{{ number_format($pendingSubmissions) }}</strong><small>pengajuan</small></span>
                    </article>
                    <article class="admin-submission-metric">
                        <span class="admin-submission-metric-icon metric-icon-blue" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><path d="M4 5h12M4 10h12M4 15h7" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/><path d="m13 13 2 2 3-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                        <span><small>Dokumen Sedang Diverifikasi</small><strong>{{ number_format($processingSubmissions) }}</strong><small>pengajuan</small></span>
                    </article>
                    <article class="admin-submission-metric">
                        <span class="admin-submission-metric-icon metric-icon-teal" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="7" stroke="currentColor" stroke-width="1.4"/><path d="m7 10 2 2 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                        <span><small>Selesai</small><strong>{{ number_format($completedSubmissions) }}</strong><small>pengajuan</small></span>
                    </article>
                </section>

                <section class="admin-submissions-card" id="pengajuan" aria-labelledby="admin-submissions-title">
                    <header class="admin-submissions-heading">
                        <div>
                            <h2 id="admin-submissions-title" class="visually-hidden">Daftar pengajuan</h2>
                        </div>
                    </header>

                    <form class="admin-submissions-filters" method="GET" action="{{ route('admin.submissions.index') }}">
                        <label class="admin-submissions-search">
                            <span class="visually-hidden">Cari pengajuan</span>
                            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" stroke="currentColor" stroke-width="1.5"/><path d="m13 13 4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
                            <input type="search" name="search" value="{{ $search }}" placeholder="Nama, nomor antrean, atau judul karya ilmiah">
                        </label>
                        <label><span>Jenis pengaju</span><select name="role"><option value="">Semua jenis</option><option value="mahasiswa" @selected($role === 'mahasiswa')>Mahasiswa</option><option value="dosen" @selected($role === 'dosen')>Dosen</option><option value="staff" @selected($role === 'staff')>Staf</option></select></label>
                        <label><span>Status</span><select name="status"><option value="">Semua status</option><option value="menunggu" @selected($status === 'menunggu')>Menunggu</option><option value="diproses" @selected($status === 'diproses')>Dokumen Sedang Diverifikasi</option><option value="selesai" @selected($status === 'selesai')>Selesai</option><option value="ditolak" @selected($status === 'ditolak')>Ditolak</option></select></label>
                        <button class="visually-hidden" type="submit">Terapkan filter</button>
                    </form>

                    @if ($submissions->isEmpty())
                        <p class="admin-submissions-empty">{{ $search || $role || $status ? 'Tidak ada pengajuan yang cocok dengan filter.' : 'Belum ada pengajuan yang tersimpan.' }}</p>
                    @else
                        <div class="admin-submissions-scroll">
                            <table class="admin-submissions-table">
                                <thead>
                                    <tr>
                                        <th scope="col">No.</th>
                                        <th scope="col">Nama pengaju</th>
                                        <th scope="col">Jenis pengaju</th>
                                        <th scope="col">Judul karya ilmiah</th>
                                        <th scope="col">Tgl. pengajuan</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($submissions as $submission)
                                        <tr id="submission-{{ $submission->id_pengajuan }}">
                                            <td>{{ $submission->row_number }}</td>
                                            <td><strong>{{ $submission->nama_lengkap }}</strong><small class="admin-submission-identifier">{{ $submission->nim_nip }}</small></td>
                                            <td>{{ match ($submission->jenis_pengaju) {
                                                'mahasiswa' => 'Mahasiswa',
                                                'dosen' => 'Dosen',
                                                'staff' => 'Staf',
                                                default => ucfirst($submission->jenis_pengaju),
                                            } }}</td>
                                            <td>{{ $submission->judul_karya }}</td>
                                            <td>{{ \Illuminate\Support\Carbon::parse($submission->tanggal_pengajuan)->locale('id')->translatedFormat('d M Y') }}</td>
                                            <td><span class="admin-submission-status status-{{ $submission->status }}">{{ match ($submission->status) {
                                                'menunggu' => 'Menunggu',
                                                'diproses' => 'Dokumen Sedang Diverifikasi',
                                                'selesai' => 'Selesai',
                                                'ditolak' => 'Ditolak',
                                                default => ucfirst($submission->status),
                                            } }}</span></td>
                                            <td><a class="admin-submission-detail" href="{{ route('admin.submissions.show', $submission->id_pengajuan) }}">Detail <span aria-hidden="true">➜</span></a></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <footer class="admin-submissions-footer">
                            @include('admin.partials.table-pagination', ['paginator' => $submissions, 'label' => 'Halaman daftar pengajuan', 'fragment' => '#pengajuan'])
                        </footer>
                    @endif
                </section>
            </div>
        </main>
    </div>
</body>
</html>
