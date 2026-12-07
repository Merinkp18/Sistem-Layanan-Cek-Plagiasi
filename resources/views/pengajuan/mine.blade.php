<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Pengecekan Saya | SILACEK</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="application-page checking-page dashboard-page">
    <div class="application-layout dashboard-layout">
        <x-applicant-sidebar active="checking" />

        <main class="application-main dashboard-main checking-content">
            <header class="application-header dashboard-header">
                <button class="mobile-sidebar-toggle dashboard-mobile-toggle" type="button" aria-controls="application-sidebar" aria-expanded="false" aria-label="Buka menu navigasi" data-sidebar-toggle>
                    <span class="mobile-sidebar-toggle-icon" aria-hidden="true"><span></span><span></span><span></span></span>
                </button>
                <div class="dashboard-header-copy">
                    <h1>Pengecekan Saya</h1>
                </div>
                @include('components.applicant-user-menu')
            </header>

            @if (session('result_repair_status'))
                <div class="result-repair-flash" role="status">{{ session('result_repair_status') }}</div>
            @endif
            @if (session('result_repair_email_warning'))
                <div class="result-repair-flash is-warning" role="status">{{ session('result_repair_email_warning') }}</div>
            @endif

            <form class="submission-history-filters" method="GET" action="{{ route('pengecekan-saya.index') }}">
                <label class="submission-history-search">
                    <span>Cari nama, NIM/NIP, atau judul</span>
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Masukkan kata kunci">
                </label>
                <label>
                    <span>Tanggal pengajuan</span>
                    <input type="date" name="date" value="{{ $filters['date'] ?? '' }}">
                </label>
                <label>
                    <span>Status</span>
                    <select name="status">
                        <option value="">Semua status</option>
                        <option value="menunggu" @selected(($filters['status'] ?? '') === 'menunggu')>Menunggu</option>
                        <option value="diproses" @selected(($filters['status'] ?? '') === 'diproses')>Sedang diverifikasi</option>
                        <option value="selesai" @selected(($filters['status'] ?? '') === 'selesai')>Selesai</option>
                        <option value="ditolak" @selected(($filters['status'] ?? '') === 'ditolak')>Ditolak</option>
                    </select>
                </label>
                <div class="submission-history-filter-actions">
                    <button type="submit">Cari</button>
                    @if (collect($filters)->filter(fn ($value) => $value !== null && $value !== '')->isNotEmpty())
                        <a href="{{ route('pengecekan-saya.index') }}">Reset</a>
                    @endif
                </div>
            </form>

            <section class="submission-table-card" aria-label="Daftar pengajuan">
                <div class="submission-table-wrap">
                    <table class="submission-table">
                        <thead>
                            <tr>
                                <th scope="col">No.</th>
                                <th scope="col">Judul Karya Ilmiah</th>
                                <th scope="col">Tanggal Pengajuan</th>
                                <th scope="col">Status</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($submissions as $submission)
                                <tr>
                                    <td data-label="No.">{{ $submission->row_number }}</td>
                                    <td class="submission-table-title" data-label="Judul Karya Ilmiah">{{ $submission->judul_karya }}</td>
                                    <td data-label="Tanggal Pengajuan">{{ $submission->submitted_date }}</td>
                                    <td data-label="Status"><span class="checking-status status-{{ $submission->status }}">{{ $submission->status_label }}</span></td>
                                    <td class="submission-table-actions" data-label="Aksi">
                                        <button class="submission-detail-button" type="button" data-submission-detail-open="submission-detail-{{ $submission->id_pengajuan }}">Lihat Detail</button>
                                        @if ($submission->result_available)
                                            <a class="submission-result-link" href="{{ route('pengecekan-saya.file', [$submission->id_pengajuan, 'file_hasil_cek']) }}">Unduh Hasil</a>
                                        @else
                                            <span class="submission-result-pending">{{ $submission->status === 'selesai' ? 'Hasil belum tersedia' : 'Hasil belum diterbitkan' }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td class="submission-table-empty" colspan="5">
                                        <h2>Belum ada pengajuan</h2>
                                        <p>Pengajuan yang Anda kirim akan tampil di halaman ini.</p>
                                        <a href="{{ route('dashboard') }}">Ajukan Pengecekan</a>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @include('admin.partials.table-pagination', ['paginator' => $submissions, 'label' => 'Halaman daftar pengajuan'])
            </section>

            @php
                $modalSubmissions = collect($submissions->items());
                if ($openSubmission && ! $modalSubmissions->contains(
                    fn ($submission): bool => (int) $submission->id_pengajuan === (int) $openSubmission->id_pengajuan
                )) {
                    $modalSubmissions->push($openSubmission);
                }
            @endphp
            @foreach ($modalSubmissions as $submission)
                @include('pengajuan.partials.detail-modal', [
                    'submission' => $submission,
                    'autoOpen' => $openSubmission
                        && (int) $openSubmission->id_pengajuan === (int) $submission->id_pengajuan,
                ])
                @include('pengajuan.partials.result-repair-modal', ['submission' => $submission])
            @endforeach
        </main>
    </div>
</body>
</html>
