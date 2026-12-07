<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Arsip Hasil Pengecekan | SILACEK</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-page admin-submissions-body admin-results-body">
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
                <a class="admin-nav-link is-active" href="{{ route('admin.results.index') }}" aria-current="page"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 5.5h5l1.5 2H17v9H3v-11Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M7 11h6" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg><span>Arsip hasil</span></a>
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

            <div class="admin-main admin-submissions-page admin-results-page">
                <header class="admin-page-heading">
                    <div><h1>Arsip Hasil Pengecekan</h1><p>Daftar pengajuan yang telah selesai dan hasil pengecekannya sudah tersedia.</p></div>
                </header>

                <section class="admin-submissions-card admin-results-card" aria-label="Daftar arsip hasil pengecekan">
                    <form class="admin-submissions-filters admin-results-filters" method="GET" action="{{ route('admin.results.index') }}">
                        <label class="admin-submissions-search">
                            <span class="visually-hidden">Cari arsip hasil</span>
                            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" stroke="currentColor" stroke-width="1.5"/><path d="m13 13 4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
                            <input type="search" name="search" value="{{ $search }}" placeholder="Cari nomor pengajuan, nama pengaju, atau judul karya ilmiah..." aria-label="Cari nomor pengajuan, nama pengaju, atau judul karya ilmiah">
                        </label>
                        <button class="admin-results-search-button" type="submit">Cari</button>
                    </form>

                    @if ($submissions->isEmpty())
                        <div class="admin-results-empty">
                            <span aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m4.5 7.5 7.5 4 7.5-4M12 12v8.5" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg></span>
                            <h2>{{ $search ? 'Arsip tidak ditemukan' : 'Belum ada hasil pengecekan' }}</h2>
                            <p>{{ $search ? 'Coba periksa kembali nomor pengajuan, nama pengaju, atau judul karya ilmiah.' : 'Pengajuan selesai dengan dokumen hasil yang tersedia akan muncul di halaman ini.' }}</p>
                        </div>
                    @else
                        <div class="admin-submissions-scroll">
                            <table class="admin-submissions-table admin-results-table">
                                <thead>
                                    <tr>
                                        <th scope="col">No.</th>
                                        <th scope="col">Nama Pengaju</th>
                                        <th scope="col">Jenis Pengguna</th>
                                        <th scope="col">Judul Karya Ilmiah</th>
                                        <th scope="col">Tanggal Pengajuan</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($submissions as $submission)
                                        <tr>
                                            <td>{{ $submission->row_number }}</td>
                                            <td><strong>{{ $submission->nama_lengkap }}</strong></td>
                                            <td>{{ match ($submission->jenis_pengaju) {
                                                'mahasiswa' => 'Mahasiswa',
                                                'dosen' => 'Dosen',
                                                'staff' => 'Staf',
                                                default => ucfirst($submission->jenis_pengaju),
                                            } }}</td>
                                            <td class="admin-results-title">{{ $submission->judul_karya }}</td>
                                            <td>{{ \Illuminate\Support\Carbon::parse($submission->tanggal_pengajuan)->locale('id')->translatedFormat('d M Y') }}</td>
                                            <td><span class="checking-status status-selesai">Selesai</span></td>
                                            <td class="admin-results-actions">
                                                <button class="admin-results-detail" type="button" data-admin-result-detail-open="admin-result-detail-{{ $submission->id_pengajuan }}">Detail</button>
                                                <button class="admin-results-view" type="button" data-admin-file-open
                                                    data-file-url="{{ route('admin.submissions.file', [$submission->id_pengajuan, 'file_hasil_cek', 'preview']) }}"
                                                    data-file-type="{{ $submission->result_mime_type }}"
                                                    data-file-label="Hasil Pengecekan {{ (int) $submission->id_pengajuan }}">Lihat Hasil</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <footer class="admin-submissions-footer">
                            @include('admin.partials.table-pagination', ['paginator' => $submissions, 'label' => 'Halaman arsip hasil pengecekan'])
                        </footer>
                    @endif
                </section>

                @foreach ($submissions as $submission)
                    <dialog class="admin-result-detail-modal" id="admin-result-detail-{{ $submission->id_pengajuan }}" aria-labelledby="admin-result-detail-title-{{ $submission->id_pengajuan }}" data-admin-result-detail-modal>
                        <header class="admin-result-detail-header">
                            <div>
                                <span>Pengajuan {{ (int) $submission->id_pengajuan }}</span>
                                <h2 id="admin-result-detail-title-{{ $submission->id_pengajuan }}">Detail Pengajuan</h2>
                                <p>Informasi pengajuan pengecekan karya ilmiah.</p>
                            </div>
                            <button type="button" aria-label="Tutup detail pengajuan" data-admin-result-detail-close>&times;</button>
                        </header>
                        <div class="admin-result-detail-body">
                            <div class="admin-result-detail-column">
                                <section class="admin-result-detail-card">
                                    <h3><span aria-hidden="true">♙</span>Informasi Pengaju</h3>
                                    <div class="admin-result-applicant">
                                        <span class="admin-result-applicant-avatar" aria-hidden="true">{{ mb_substr($submission->nama_lengkap, 0, 1) }}</span>
                                        <div><strong>{{ $submission->nama_lengkap }}</strong><span>{{ match ($submission->jenis_pengaju) {
                                            'mahasiswa' => 'Mahasiswa',
                                            'dosen' => 'Dosen',
                                            'staff' => 'Staf',
                                            default => ucfirst($submission->jenis_pengaju),
                                        } }}</span></div>
                                    </div>
                                    <dl class="admin-result-detail-fields">
                                        <div><dt>NIM / NIP</dt><dd>{{ $submission->nim_nip ?: '-' }}</dd></div>
                                        <div><dt>Email</dt><dd>{{ $submission->email ?: '-' }}</dd></div>
                                        <div><dt>No. Handphone</dt><dd>{{ $submission->no_hp ?: '-' }}</dd></div>
                                        <div><dt>Program Studi / Unit</dt><dd>{{ $submission->jurusan ?: '-' }}</dd></div>
                                    </dl>
                                </section>

                                <section class="admin-result-detail-card">
                                    <h3><span aria-hidden="true">▤</span>Informasi Karya Ilmiah</h3>
                                    <dl class="admin-result-detail-fields admin-result-work-fields">
                                        <div class="admin-result-detail-wide"><dt>Judul Karya Ilmiah</dt><dd>{{ $submission->judul_karya }}</dd></div>
                                        @if ($submission->jenis_pengaju === 'mahasiswa')
                                            <div><dt>Jenis Karya Ilmiah</dt><dd>{{ $submission->jenis_pengajuan_label }}</dd></div>
                                        @endif
                                        <div><dt>Tanggal Pengajuan</dt><dd>{{ \Illuminate\Support\Carbon::parse($submission->tanggal_pengajuan)->locale('id')->translatedFormat('d M Y') }}</dd></div>
                                        <div><dt>Nomor Antrean</dt><dd>{{ (int) $submission->id_pengajuan }}</dd></div>
                                    </dl>
                                </section>

                                <section class="admin-result-detail-card admin-result-timeline">
                                    <h3><span aria-hidden="true">◷</span>Status Pengajuan</h3>
                                    <div class="admin-result-completion">
                                        <span aria-hidden="true">✓</span>
                                        <div><strong>Pengajuan Selesai</strong><small>Dokumen hasil pengecekan telah tersedia.</small></div>
                                    </div>
                                </section>
                            </div>

                            <div class="admin-result-detail-column">
                                <section class="admin-result-detail-card">
                                    <h3><span aria-hidden="true">▱</span>File yang Diupload</h3>
                                    @forelse ($submission->archive_files as $file)
                                        <div class="admin-result-file">
                                            <span class="admin-result-file-icon" aria-hidden="true">▤</span>
                                            <div><strong>{{ $file['label'] }}</strong><small>{{ strtoupper(pathinfo($file['name'], PATHINFO_EXTENSION)) }} · {{ number_format($file['size'] / 1048576, 2) }} MB</small></div>
                                            <button type="button" data-admin-file-open
                                                data-file-url="{{ route('admin.submissions.file', [$submission->id_pengajuan, $file['field'], 'preview']) }}"
                                                data-file-type="{{ $file['mime_type'] }}"
                                                data-file-extension="{{ strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) }}"
                                                data-file-label="{{ $file['label'] }}">Lihat</button>
                                        </div>
                                    @empty
                                        <p class="admin-result-files-empty">Tidak ada dokumen pendukung yang tersimpan.</p>
                                    @endforelse
                                </section>

                                <section class="admin-result-detail-card admin-result-available-card">
                                    <h3><span aria-hidden="true">●</span>Hasil Pengecekan</h3>
                                    <div class="admin-result-available">
                                        <span class="admin-result-file-icon" aria-hidden="true">▤</span>
                                        <div><strong>Hasil Pengecekan</strong><small>{{ strtoupper(pathinfo($submission->file_hasil_cek, PATHINFO_EXTENSION)) }} · {{ number_format(\Illuminate\Support\Facades\Storage::disk('local')->size($submission->file_hasil_cek) / 1048576, 2) }} MB</small></div>
                                        <button type="button" data-admin-file-open
                                            data-file-url="{{ route('admin.submissions.file', [$submission->id_pengajuan, 'file_hasil_cek', 'preview']) }}"
                                            data-file-type="{{ $submission->result_mime_type }}"
                                            data-file-label="Hasil Pengecekan">Lihat</button>
                                    </div>
                                    <p class="admin-result-available-note">Hasil pengecekan telah tersedia. Buka pratinjau untuk melihat atau mengunduh dokumen.</p>
                                </section>
                            </div>
                        </div>
                        <footer class="admin-result-detail-footer">
                            <button type="button" data-admin-result-detail-close>Tutup</button>
                        </footer>
                    </dialog>
                @endforeach
            </div>
        </main>
    </div>

    <dialog class="admin-file-preview-modal" data-admin-file-modal aria-labelledby="admin-file-modal-title">
        <header>
            <div><span>Pratinjau Dokumen</span><h2 id="admin-file-modal-title" data-admin-file-title>Hasil Pengecekan</h2></div>
            <button type="button" aria-label="Tutup pratinjau" data-admin-file-close>&times;</button>
        </header>
        <div class="admin-file-preview-content">
            <img data-admin-file-image alt="" hidden>
            <iframe data-admin-file-pdf title="Pratinjau hasil pengecekan PDF" hidden></iframe>
            <p data-admin-file-fallback hidden>Pratinjau langsung tidak tersedia untuk format file ini. Buka file di tab baru atau unduh dokumen asli.</p>
        </div>
        <footer>
            <a data-admin-file-open-link target="_blank" rel="noopener">Buka di tab baru</a>
            <a class="admin-detail-download" data-admin-file-download>Download Hasil</a>
        </footer>
    </dialog>
</body>
</html>
