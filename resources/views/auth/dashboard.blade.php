<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Dashboard | SILACEK</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="application-page dashboard-page">
    <div class="application-layout dashboard-layout">
        <aside class="application-sidebar dashboard-sidebar" id="application-sidebar">
            <div class="dashboard-sidebar-header">
                <a class="application-brand" href="{{ route('dashboard') }}" aria-label="SILACEK">
                    <svg viewBox="0 0 32 26" fill="none" aria-hidden="true"><path d="M2 3.5c5.4-1.4 10-.6 14 2.5v17c-4-3.1-8.6-3.9-14-2.5v-17ZM30 3.5c-5.4-1.4-10-.6-14 2.5v17c4-3.1 8.6-3.9 14-2.5v-17Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M16 6v17" stroke="currentColor" stroke-width="1.8"/></svg>
                    <span>SILACEK</span>
                </a>
                <button class="mobile-sidebar-toggle dashboard-sidebar-toggle" type="button" aria-controls="application-sidebar" aria-expanded="true" aria-label="Ciutkan menu navigasi" data-sidebar-toggle>
                    <span class="mobile-sidebar-toggle-icon" aria-hidden="true"><span></span><span></span><span></span></span>
                </button>
            </div>
            <nav aria-label="Navigasi utama">
                <a class="sidebar-link is-active" href="{{ route('dashboard') }}" aria-label="Dashboard" title="Dashboard" aria-current="page"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="2.5" y="2.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.5"/><rect x="11.5" y="2.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.5"/><rect x="2.5" y="11.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.5"/><rect x="11.5" y="11.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.5"/></svg><span>Dashboard</span></a>
                <a class="sidebar-link" href="{{ route('pengecekan-saya.index') }}" aria-label="Pengecekan Saya" title="Pengecekan Saya"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" stroke="currentColor" stroke-width="1.5"/><path d="m13 13 4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg><span>Pengecekan Saya</span></a>
                <a class="sidebar-link" href="{{ route('profile.edit') }}" aria-label="Profil" title="Profil"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="10" cy="6" r="3" stroke="currentColor" stroke-width="1.5"/><path d="M4 17c.4-3.1 2.4-4.8 6-4.8s5.6 1.7 6 4.8H4Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg><span>Profil</span></a>
            </nav>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="sidebar-logout" type="submit" aria-label="Keluar" title="Keluar"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M8 3H4v14h4M11 6l4 4-4 4M6 10h9" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Keluar</span></button>
            </form>
        </aside>

        <main class="application-main dashboard-main">
            <header class="application-header dashboard-header">
                <button class="mobile-sidebar-toggle dashboard-mobile-toggle" type="button" aria-controls="application-sidebar" aria-expanded="false" aria-label="Buka menu navigasi" data-sidebar-toggle>
                    <span class="mobile-sidebar-toggle-icon" aria-hidden="true"><span></span><span></span><span></span></span>
                </button>
                <div class="dashboard-header-copy">
                    <h1>Dashboard</h1>
                </div>
                @include('components.applicant-user-menu')
            </header>

            <section class="dashboard-welcome">
                <span class="dashboard-welcome-avatar" aria-hidden="true">
                    <svg viewBox="0 0 48 48" fill="none"><circle cx="24" cy="16" r="8" fill="currentColor"/><path d="M8 42c.8-9.2 6.2-14 16-14s15.2 4.8 16 14H8Z" fill="currentColor"/></svg>
                </span>
                <div class="dashboard-welcome-copy">
                    <h1>Selamat datang, {{ session('actor_name') }}</h1>
                    <p>Semoga proses pengecekan karya ilmiah Anda berjalan lancar.</p>
                </div>
            </section>

            <div class="dashboard-content">
                @if (session('profile_completed'))
                    <div class="profile-notice" role="status">{{ session('profile_completed') }}</div>
                @endif
                @if (session('submission_id'))
                    <div class="profile-notice" role="status">
                        Pengajuan berhasil dikirim dan sedang menunggu pengecekan.
                    </div>
                @endif
                @if (session('submission_email_warning'))
                    <div class="submission-alert" role="status">{{ session('submission_email_warning') }}</div>
                @endif
                @if ($errors->any())
                    <div class="submission-alert" role="alert">
                        <strong>Pengajuan belum dapat dikirim:</strong>
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <section class="dashboard-process-card" aria-label="Status dan pengajuan pengecekan">
                    <section class="dashboard-progress-card" aria-label="Tahapan pengecekan">
                        <ol class="dashboard-progress">
                            @foreach ([
                                1 => ['title' => 'Pengajuan', 'icon' => '1'],
                                2 => ['title' => 'Proses Pengecekan', 'icon' => '2'],
                                3 => ['title' => 'Hasil Pengecekan', 'icon' => '3'],
                            ] as $step => $item)
                                <li class="{{ $dashboardProgress >= $step ? 'is-reached' : '' }} {{ $dashboardProgress === $step ? 'is-current' : '' }}">
                                    <span aria-hidden="true">{!! $dashboardProgress > $step ? '&#10003;' : $item['icon'] !!}</span>
                                    <small>{{ $item['title'] }}</small>
                                </li>
                            @endforeach
                        </ol>
                    </section>

                    <section class="dashboard-apply-card">
                        <span class="dashboard-apply-icon" aria-hidden="true">
                            <svg viewBox="0 0 40 40" fill="none"><path d="M11 4.5h13l7 7v14M24 5v7h7M15 19h9M15 23h7M11 4.5v29h13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="29" cy="29" r="8" fill="currentColor"/><path d="M29 25v8M25 29h8" stroke="white" stroke-width="2" stroke-linecap="round"/></svg>
                        </span>
                        <div class="dashboard-apply-copy">
                            <h2>Ajukan Pengecekan Karya Ilmiah</h2>
                            <p>Pastikan karya ilmiah dan file SK Anda sudah sesuai dengan ketentuan.<br class="desktop-only"> Klik tombol di samping untuk memulai pengajuan.</p>
                        </div>
                        <div class="dashboard-apply-action">
                            @if ($activeSubmission)
                                <button class="submit-button dashboard-action" type="button" disabled aria-describedby="dashboard-pending">
                                    {{ $activeSubmission->status === 'selesai' && ! $activeSubmission->file_hasil_cek ? 'Hasil belum tersedia' : 'Pengajuan diproses' }}
                                </button>
                                <small id="dashboard-pending">
                                    @if ($activeSubmission->status === 'selesai' && ! $activeSubmission->file_hasil_cek)
                                        Pengajuan baru dapat dilakukan setelah hasil pengecekan sebelumnya tersedia.
                                    @else
                                        Pengajuan baru dapat dilakukan setelah proses pengecekan selesai.
                                    @endif
                                </small>
                            @else
                                <button class="submit-button dashboard-action" type="button" data-dashboard-modal-open>
                                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m2 9 16-7-6.5 16-2.8-6.3L2 9Z" fill="currentColor"/><path d="m8.7 11.7 4.1-4.1" stroke="white" stroke-width="1.2" stroke-linecap="round"/></svg>
                                    Pengajuan Sekarang
                                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 10h13m-5-5 5 5-5 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </button>
                                <small>Pengajuan baru dapat dilakukan setelah hasil pengecekan sebelumnya tersedia.</small>
                            @endif
                        </div>
                    </section>
                </section>

                <div class="dashboard-lower-grid">
                    <section class="dashboard-table-card">
                        <header class="dashboard-card-heading">
                            <h2><span aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><path d="M5 2.5h7l3 3v12H5v-15Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="M12 2.5v3h3M7.5 9h5M7.5 12h5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg></span> Riwayat Pengajuan</h2>
                            <a href="{{ route('pengecekan-saya.index') }}">Lihat semua</a>
                        </header>
                        <div class="dashboard-table-wrap">
                            <table class="dashboard-submissions-table">
                                <thead>
                                    <tr>
                                        <th>No.</th>
                                        <th>Judul Karya Ilmiah</th>
                                        <th>Tanggal Pengajuan</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($recentSubmissions as $submission)
                                        <tr>
                                            <td>{{ $submission->row_number }}</td>
                                            <td>{{ $submission->judul_karya }}</td>
                                            <td>{{ \Illuminate\Support\Carbon::parse($submission->tanggal_pengajuan)->locale('id')->translatedFormat('d M Y') }}</td>
                                            <td><span class="checking-status status-{{ $submission->status }}">{{ $submission->status_label }}</span></td>
                                            <td><button class="submission-detail-button" type="button" data-submission-detail-open="submission-detail-{{ $submission->id_pengajuan }}">Detail</button></td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td class="dashboard-table-empty" colspan="5">
                                                <span class="dashboard-empty-icon" aria-hidden="true" style="display:grid;width:38px;height:38px;place-items:center;margin:5px auto;border-radius:50%;background:#eff6fa;color:#9bbbd0"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" style="display:block;width:24px;height:24px;max-width:24px;max-height:24px"><path d="M6 3h8l4 4v14H6V3Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M14 3v5h5M9 12h6M9 16h6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></span>
                                                <strong>Belum ada pengajuan</strong>
                                                <small>Silakan ajukan pengecekan karya ilmiah Anda.</small>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="dashboard-guide">
                        <h2><span aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="7" fill="currentColor"/><path d="M10 9v4M10 6.5h.01" stroke="white" stroke-width="1.6" stroke-linecap="round"/></svg></span> Panduan Penggunaan SILACEK</h2>
                        <ol>
                            <li>Pastikan Anda sudah melengkapi profil dan mengikuti akun Instagram &amp; TikTok SILACEK.</li>
                            <li>Klik Ajukan Pengecekan, lalu unggah dokumen yang sesuai persyaratan pengajuan Anda.</li>
                            <li>Tunggu proses pengecekan oleh admin. Anda akan mendapatkan notifikasi jika hasil sudah tersedia.</li>
                            <li>Cek status dan hasil pengecekan melalui menu Pengecekan Saya.</li>
                        </ol>
                    </section>
                </div>
            </div>

            @foreach ($recentSubmissions as $submission)
                @include('pengajuan.partials.detail-modal', ['submission' => $submission])
                @include('pengajuan.partials.result-repair-modal', ['submission' => $submission])
            @endforeach

            <dialog class="submission-modal" id="submission-modal" aria-labelledby="submission-modal-title" data-dashboard-modal @if ($errors->hasAny(['jenis_pengajuan', 'judul_karya', 'file_karya', 'file_sk'])) open @endif>
                <div class="submission-modal-header">
                    <div>
                        <p class="eyebrow">Pengajuan Baru</p>
                        <h2 id="submission-modal-title">Ajukan Pengecekan</h2>
                        <p>Unggah dokumen karya ilmiah sesuai persyaratan.</p>
                    </div>
                    <button class="modal-close" type="button" aria-label="Tutup" data-dashboard-modal-close>&times;</button>
                </div>
                <form method="POST" action="{{ route('pengajuan.store') }}" enctype="multipart/form-data" class="submission-modal-form">
                    @csrf
                    @if (session('actor_role') === 'mahasiswa')
                        <fieldset class="submission-type-field">
                            <legend>Jenis pengajuan <span>*</span></legend>
                            <div class="submission-type-options">
                                <label class="submission-type-card" data-submission-type-card>
                                    <input class="visually-hidden" type="radio" name="jenis_pengajuan" value="proposal" @checked(old('jenis_pengajuan') === 'proposal') required>
                                    <span class="submission-type-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M6 3.5h8l4 4V20H6V3.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M14 3.5v4h4M9 12h6M9 15.5h6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></span>
                                    <span class="submission-type-copy"><strong>Proposal</strong><small>Pengajuan pengecekan proposal penelitian.</small></span>
                                    <span class="submission-type-indicator" aria-hidden="true"></span>
                                </label>
                                <label class="submission-type-card" data-submission-type-card>
                                    <input class="visually-hidden" type="radio" name="jenis_pengajuan" value="skripsi" @checked(old('jenis_pengajuan') === 'skripsi') required>
                                    <span class="submission-type-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M4 5.5c2.8-.8 5.3-.4 8 1.5v13c-2.7-1.9-5.2-2.3-8-1.5v-13ZM20 5.5c-2.8-.8-5.3-.4-8 1.5v13c2.7-1.9 5.2-2.3 8-1.5v-13Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M7 10h2.5M14.5 10H17" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg></span>
                                    <span class="submission-type-copy"><strong>Skripsi</strong><small>Pengajuan pengecekan skripsi atau tugas akhir.</small></span>
                                    <span class="submission-type-indicator" aria-hidden="true"></span>
                                </label>
                            </div>
                            @error('jenis_pengajuan') <span class="field-error">{{ $message }}</span> @enderror
                        </fieldset>
                    @endif
                    <div class="submission-field submission-field-full">
                        <label for="judul_karya">Judul karya ilmiah <span>*</span></label>
                        <input id="judul_karya" name="judul_karya" type="text" value="{{ old('judul_karya') }}" maxlength="255" required>
                        @error('judul_karya') <span class="field-error">{{ $message }}</span> @enderror
                    </div>
                    <div class="submission-field submission-field-full">
                        <label for="file_karya">File karya ilmiah <span>*</span></label>
                        <input id="file_karya" name="file_karya" type="file" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required>
                        <small class="field-hint">PDF, DOC, atau DOCX · Maksimal 20 MB</small>
                        <small class="submission-document-note"><strong>Catatan:</strong> Dokumen yang diunggah mulai dari bagian bab 1. Tidak perlu menyertakan cover, daftar isi, kata pengantar, lembar pengesahan, daftar pustaka, maupun bagian lainnya di luar bab karya ilmiah.</small>
                        @error('file_karya') <span class="field-error">{{ $message }}</span> @enderror
                    </div>
                    @if (session('actor_role') === 'mahasiswa')
                        <div class="submission-field submission-field-full" data-sk-field @if (old('jenis_pengajuan') !== 'skripsi') hidden @endif>
                            <label for="file_sk">File SK <span>*</span></label>
                            <input id="file_sk" name="file_sk" type="file" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" @if (old('jenis_pengajuan') !== 'skripsi') disabled @else required @endif>
                            <small class="field-hint">PDF, DOC, atau DOCX · Maksimal 20 MB</small>
                            @error('file_sk') <span class="field-error">{{ $message }}</span> @enderror
                        </div>
                    @endif
                    <div class="submission-modal-actions">
                        <button class="secondary-button" type="button" data-dashboard-modal-close>Batal</button>
                        <button class="submit-button" type="submit">Kirim Pengajuan</button>
                    </div>
                </form>
            </dialog>
        </main>
    </div>
</body>
</html>
