<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Detail Pengajuan | SILACEK</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-page admin-submissions-body admin-submission-detail-body">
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

            <div class="admin-main admin-detail-main">
                <header class="admin-page-heading">
                    <div><h1>Detail Pengajuan</h1><p>Tinjau dokumen, perbarui status, dan kelola hasil pengecekan.</p></div>
                    <a class="admin-export admin-detail-back" href="{{ route('admin.submissions.index') }}"><span aria-hidden="true"></span>Kembali ke Daftar</a>
                </header>

                @if (session('status_saved'))
                    <div class="admin-detail-flash is-success" role="status">{{ session('status_saved') }}</div>
                @endif
                @if (session('result_saved'))
                    <div class="admin-detail-flash {{ session('notification_failed') ? 'is-warning' : 'is-success' }}" role="status">{{ session('result_saved') }}</div>
                @endif
                @if (session('result_cleanup_warning'))
                    <div class="admin-detail-flash is-warning" role="status">{{ session('result_cleanup_warning') }}</div>
                @endif

                <form id="admin-review-form" method="POST" action="{{ route('admin.submissions.status', $submission->id_pengajuan) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="admin-detail-grid">
                        <div class="admin-detail-column">
                            <section class="admin-detail-card">
                            <header class="admin-detail-card-heading">
                                <h2><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="10" cy="6.5" r="3" stroke="currentColor" stroke-width="1.4"/><path d="M4 17c.4-3.2 2.4-4.8 6-4.8s5.6 1.6 6 4.8" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>Informasi Pengaju</h2>
                                @if ($socialProofs)
                                    <details class="admin-social-proofs">
                                        <summary class="admin-detail-card-action"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M2.5 10s2.7-4.5 7.5-4.5 7.5 4.5 7.5 4.5-2.7 4.5-7.5 4.5S2.5 10 2.5 10Z" stroke="currentColor" stroke-width="1.4"/><circle cx="10" cy="10" r="2" stroke="currentColor" stroke-width="1.4"/></svg>Lihat Persyaratan Follow</summary>
                                        <div class="admin-social-proofs-panel">
                                            <h3>Bukti Mengikuti Akun Resmi</h3>
                                            <ul>
                                                @foreach ($socialProofs as $proof)
                                                    <li>
                                                        <span><strong>{{ $proof['label'] }}</strong><small>{{ strtoupper(pathinfo((string) ($submission->{$proof['field']}), PATHINFO_EXTENSION)) }} · {{ number_format($proof['size'] / 1048576, 2) }} MB</small></span>
                                                        <button type="button" data-admin-file-open
                                                            data-file-url="{{ route('admin.submissions.file', [$submission->id_pengajuan, $proof['field'], 'preview']) }}"
                                                            data-file-type="{{ $proof['mime_type'] }}"
                                                            data-file-label="{{ $proof['label'] }}">Lihat Bukti</button>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    </details>
                                @endif
                            </header>
                            <div class="admin-detail-person-summary">
                                <span class="admin-detail-person-icon" aria-hidden="true"><svg viewBox="0 0 32 32" fill="none"><circle cx="16" cy="11" r="5" stroke="currentColor" stroke-width="1.7"/><path d="M6 27c.5-5.3 3.8-8 10-8s9.5 2.7 10 8H6Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg></span>
                                <dl class="admin-detail-person-grid">
                                    <div><dt>Nama Lengkap</dt><dd>{{ $submission->nama_lengkap }}</dd></div>
                                    <div><dt>NIM / NIP</dt><dd>{{ $submission->nim_nip }}</dd></div>
                                    <div><dt>Jenis Pengguna</dt><dd>{{ match ($submission->jenis_pengaju) { 'mahasiswa' => 'Mahasiswa', 'dosen' => 'Dosen', 'staff' => 'Staff', default => ucfirst($submission->jenis_pengaju) } }}</dd></div>
                                    <div><dt>Email</dt><dd>{{ $submission->email }}</dd></div>
                                    <div><dt>Nomor Handphone</dt><dd>{{ $submission->no_hp ?: '-' }}</dd></div>
                                    <div><dt>Program Studi / Unit</dt><dd>{{ $submission->jurusan ?: '-' }}</dd></div>
                                </dl>
                            </div>
                            </section>

                            <section class="admin-detail-card admin-detail-work-card">
                            <header class="admin-detail-card-heading">
                                <h2><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 4h6l1.5 2H17v10H3V4Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M6 9h8M6 12h6" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>Informasi Karya Ilmiah</h2>
                                <span class="admin-detail-status status-{{ $submission->status }}">{{ match ($submission->status) {
                                    'menunggu' => 'Menunggu',
                                    'diproses' => 'Dokumen Sedang Diverifikasi',
                                    'selesai' => 'Selesai',
                                    'ditolak' => 'Ditolak',
                                    default => ucfirst($submission->status),
                                } }}</span>
                            </header>
                            <div class="admin-detail-work-summary">
                                <span class="admin-detail-work-icon" aria-hidden="true"><svg viewBox="0 0 32 32" fill="none"><path d="M8 4h11l6 6v18H8V4Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M19 4v7h6M12 16h9M12 20h9M12 24h6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg></span>
                                <dl class="admin-detail-work-grid">
                                    <div class="admin-detail-work-title"><dt>Judul Karya Ilmiah</dt><dd>{{ $submission->judul_karya }}</dd></div>
                                    @if ($submission->jenis_pengaju === 'mahasiswa')
                                        <div><dt>Jenis Karya Ilmiah</dt><dd>{{ $submission->jenis_pengajuan_label }}</dd></div>
                                    @endif
                                    <div><dt>Tanggal Pengajuan</dt><dd>{{ $submittedDate }}</dd></div>
                                    <div><dt>Nomor Antrean</dt><dd>{{ (int) $queueNumber }}</dd></div>
                                </dl>
                            </div>

                            <div class="admin-detail-files" aria-label="Dokumen karya ilmiah">
                                @foreach ($workDocuments as $document)
                                    <div class="admin-detail-file">
                                        <span class="admin-detail-file-icon {{ $document['field'] === 'file_karya' ? 'is-pdf' : 'is-document' }}" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><path d="M5 2.5h7l3 3v12H5v-15Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M12 2.5v3h3M7.5 9h5M7.5 12h5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg></span>
                                        <span class="admin-detail-file-copy">
                                            <strong title="{{ $document['name'] }}">{{ $document['label'] }}</strong>
                                            @if ($document['exists'])
                                                <small>{{ $document['extension'] ?: 'Dokumen' }} · {{ number_format($document['size'] / 1048576, 2) }} MB</small>
                                            @else
                                                <small class="admin-detail-file-missing">File {{ $document['label'] }} belum tersedia di penyimpanan.</small>
                                            @endif
                                        </span>
                                        @if ($document['exists'])
                                            <button class="admin-detail-file-action" type="button" data-admin-file-open
                                                data-file-url="{{ route('admin.submissions.file', [$submission->id_pengajuan, $document['field'], 'preview']) }}"
                                                data-file-type="{{ $document['mime_type'] ?: 'application/octet-stream' }}"
                                                data-file-extension="{{ strtolower($document['extension']) }}"
                                                data-file-label="{{ $document['label'] }}">Lihat &amp; Unduh</button>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            </section>
                            <footer class="admin-detail-footer">
                                <div><strong data-review-submit-copy>Pilih Selesai atau Ditolak setelah pemeriksaan.</strong><span data-review-submit-help>Pengajuan hanya selesai setelah laporan berhasil disimpan.</span></div>
                                <button class="admin-detail-submit-result" type="submit" form="admin-review-form" data-review-submit-button disabled><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m3 3 14 7-14 7 2.5-7L3 3Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M5.5 10H17" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg><span data-review-submit-label>Simpan Hasil</span></button>
                            </footer>
                        </div>

                        <div class="admin-detail-column">
                        <section class="admin-detail-card admin-detail-status-card">
                            <h2><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 5h14M5 10h10M7 15h6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>Status Pengajuan</h2>
                            <div class="admin-detail-status-form">
                                <label class="visually-hidden" for="submission-status">Hasil pemeriksaan</label>
                                <select id="submission-status" name="status" required data-admin-review-status
                                    data-result-exists="{{ $resultExists ? 'true' : 'false' }}">
                                    <option value="" @selected(! in_array(old('status'), ['selesai', 'ditolak'], true))>Pilih hasil pemeriksaan</option>
                                    <option value="selesai" @selected(old('status') === 'selesai')>Selesai</option>
                                    <option value="ditolak" @selected(old('status') === 'ditolak')>Ditolak</option>
                                </select>
                            </div>
                            <div class="admin-detail-rejection-field" data-rejection-field @if (old('status') !== 'ditolak') hidden @endif>
                                <label for="alasan_penolakan">Alasan penolakan <span>(wajib)</span></label>
                                <textarea id="alasan_penolakan" name="alasan_penolakan" rows="3" maxlength="2000" data-rejection-note>{{ old('alasan_penolakan', $submission->alasan_penolakan) }}</textarea>
                                @error('alasan_penolakan')<small class="admin-detail-error">{{ $message }}</small>@enderror
                            </div>
                            @error('status')<small class="admin-detail-error">{{ $message }}</small>@enderror
                            <p class="admin-detail-status-help">Status otomatis menjadi “Dokumen Sedang Diverifikasi” saat detail pengajuan dibuka untuk pemeriksaan.</p>
                        </section>

                        <section class="admin-detail-card admin-detail-result-card" data-result-card data-keep-visible="{{ $resultExists && $submission->status === 'selesai' ? 'true' : 'false' }}" @if ((!$resultExists || $submission->status !== 'selesai') && old('status') !== 'selesai') hidden @endif>
                            <h2><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M4 5h12M4 10h12M4 15h7" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/><path d="m13 13 2 2 3-4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>Hasil Pengecekan</h2>
                            @if ($resultRepairRequests->isNotEmpty())
                                @php($repairRequest = $resultRepairRequests->first())
                                <section class="admin-result-repair-summary" aria-labelledby="admin-result-repair-title">
                                    <header>
                                        <h3 id="admin-result-repair-title">Permintaan Perbaikan dari Pengaju</h3>
                                        <span class="repair-status repair-status-{{ $repairRequest->status }}">{{ $repairRequest->status_label }}</span>
                                    </header>
                                    <p><strong>{{ $submission->nama_lengkap }}</strong> mengajukan perbaikan hasil.</p>
                                    <blockquote>{{ $repairRequest->reason }}</blockquote>
                                </section>
                            @endif
                            <div class="admin-result-fields" data-result-field @if (old('status') !== 'selesai') hidden @endif>
                                <label class="admin-detail-field-label" for="laporan_hasil">Laporan Turnitin</label>
                                <label class="admin-result-upload" for="laporan_hasil" data-file-dropzone>
                                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M10 13V4m0 0L6.5 7.5M10 4l3.5 3.5M4 13v3h12v-3" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    <strong data-selected-file>Pilih atau tarik file laporan</strong>
                                    <small>PDF maksimal 10 MB</small>
                                    <input id="laporan_hasil" name="laporan_hasil" type="file" accept="application/pdf,.pdf" @if (!$resultExists && old('status') === 'selesai') required @endif data-result-file>
                                </label>
                                @error('laporan_hasil')<small class="admin-detail-error">{{ $message }}</small>@enderror

                                <p class="admin-detail-result-help">Pengajuan menjadi Selesai setelah file PDF berhasil diunggah dan disimpan.</p>
                            </div>
                            @if ($resultExists && $submission->status === 'selesai')
                                <div class="admin-existing-result">
                                    <span>Hasil saat ini: <strong>{{ $resultDownloadName }}</strong></span>
                                    <a href="{{ route('admin.submissions.file', [$submission->id_pengajuan, 'file_hasil_cek']) }}">Unduh</a>
                                </div>
                                <details class="admin-result-replace" @if ($errors->has('hasil_pengganti')) open @endif>
                                    <summary class="admin-detail-retry-email">Edit Hasil Pengecekan</summary>
                                    <div class="admin-result-replace-fields">
                                        <p>Unggah PDF baru untuk menggantikan hasil saat ini. Status pengajuan tetap Selesai.</p>
                                        <label class="admin-result-upload" for="hasil_pengganti" data-file-dropzone>
                                            <strong data-selected-file aria-live="polite">Pilih file hasil pengecekan baru</strong>
                                            <small>PDF maksimal 10 MB</small>
                                            <input id="hasil_pengganti" name="hasil_pengganti" type="file" accept="application/pdf,.pdf" form="admin-result-replacement-form" required>
                                        </label>
                                        @error('hasil_pengganti')<small class="admin-detail-error">{{ $message }}</small>@enderror
                                        <button class="admin-detail-retry-email" type="submit" form="admin-result-replacement-form">Simpan Hasil Baru</button>
                                    </div>
                                </details>
                                @if (! $submission->hasil_email_sent_at)
                                    <button class="admin-detail-retry-email" type="submit" form="admin-notification-retry">Kirim Ulang Notifikasi</button>
                                @endif
                            @endif
                        </section>

                    </div>
                </form>

                @if ($resultExists && $submission->status === 'selesai' && ! $submission->hasil_email_sent_at)
                    <form id="admin-notification-retry" method="POST" action="{{ route('admin.submissions.notification', $submission->id_pengajuan) }}">@csrf</form>
                @endif
                @if ($resultExists && $submission->status === 'selesai')
                    <form id="admin-result-replacement-form" method="POST" action="{{ route('admin.submissions.result.replace', $submission->id_pengajuan) }}" enctype="multipart/form-data">@csrf</form>
                @endif
            </div>
            <dialog class="admin-file-preview-modal" data-admin-file-modal aria-labelledby="admin-file-modal-title">
                <header>
                    <div><span>Pratinjau Dokumen</span><h2 id="admin-file-modal-title" data-admin-file-title>Dokumen</h2></div>
                    <button type="button" aria-label="Tutup pratinjau" data-admin-file-close>&times;</button>
                </header>
                <div class="admin-file-preview-content">
                    <img data-admin-file-image alt="" hidden>
                    <iframe data-admin-file-pdf title="Pratinjau dokumen PDF" hidden></iframe>
                    <p data-admin-file-fallback hidden>Pratinjau langsung tidak tersedia untuk format file ini. Buka file di tab baru atau unduh dokumen asli.</p>
                </div>
                <footer>
                    <a data-admin-file-open-link target="_blank" rel="noopener">Buka di tab baru</a>
                    <a class="admin-detail-download" data-admin-file-download>Download Dokumen</a>
                </footer>
            </dialog>
        </main>
    </div>
</body>
</html>
