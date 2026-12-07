<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Laporan | SILACEK</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-page admin-submissions-body admin-reports-body">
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
                <a class="admin-nav-link is-active" href="{{ route('admin.reports.index') }}" aria-current="page"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 16.5V10m7 6.5V4m7 12.5V7" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg><span>Laporan</span></a>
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

            <div class="admin-main admin-reports-page">
                <header class="admin-page-heading">
                    <span class="admin-reports-title-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M5 3.5h10l4 4V20H5V3.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M15 3.5V8h4M8 12h8m-8 3h5m-5 3h7" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></span>
                    <div><h1>Laporan</h1><p>Unduh laporan data pengajuan pengecekan karya ilmiah dalam periode tertentu.</p></div>
                </header>

                @if ($errors->any())
                    <div class="admin-reports-notice" role="alert">{{ $errors->first() }}</div>
                @endif

                <section class="admin-report-options-card" aria-labelledby="admin-report-options-title">
                    <header class="admin-report-section-heading">
                        <span class="admin-report-heading-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><path d="M10 2.5v10m0 0 3.5-3.5M10 12.5 6.5 9M3.5 13v3.5h13V13" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                        <div><h2 id="admin-report-options-title">Pilih Jenis Laporan</h2><p>Tentukan periode untuk melihat laporan, lalu pilih PDF atau Excel untuk mengunduh.</p></div>
                    </header>

                    <div class="admin-report-options">
                        <form class="admin-report-option report-weekly" method="GET" action="{{ route('admin.reports.index') }}">
                            <input type="hidden" name="report_type" value="weekly">
                            <span class="admin-report-option-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><rect x="4" y="5" width="16" height="15" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M8 3v4m8-4v4M4 10h16M8 14h2m4 0h2m-8 3h2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></span>
                            <span class="admin-report-option-copy"><strong>Laporan Mingguan</strong><small>Rekap berdasarkan minggu kalender Senin–Minggu</small></span>
                            <div class="admin-report-filters">
                                <label>Tahun<select name="year" required>@foreach ($years as $year)<option value="{{ $year }}" @selected((int) ($selected['year'] ?? now()->year) === $year)>{{ $year }}</option>@endforeach</select></label>
                                <label>Bulan<select name="month" required>@foreach (range(1, 12) as $month)<option value="{{ $month }}" @selected((int) ($selected['month'] ?? now()->month) === $month)>{{ \Illuminate\Support\Carbon::create()->month($month)->locale('id')->translatedFormat('F') }}</option>@endforeach</select></label>
                                <label>Minggu<select name="week_start" required><option value="">Pilih minggu</option>@foreach ($weeks as $week)<option value="{{ $week['start'] }}" @selected(($selected['week_start'] ?? '') === $week['start'])>{{ $week['label'] }}</option>@endforeach</select></label>
                            </div>
                            <button class="admin-report-preview-button" type="submit">Tampilkan</button>
                        </form>

                        <form class="admin-report-option report-monthly" method="GET" action="{{ route('admin.reports.index') }}">
                            <input type="hidden" name="report_type" value="monthly">
                            <span class="admin-report-option-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><rect x="4" y="5" width="16" height="15" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M8 3v4m8-4v4M4 10h16M8 14h2m4 0h2m-8 3h2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></span>
                            <span class="admin-report-option-copy"><strong>Laporan Bulanan</strong><small>Rekap triwulan (tiga bulan)</small></span>
                            <div class="admin-report-filters">
                                <label>Tahun<select name="year" required>@foreach ($years as $year)<option value="{{ $year }}" @selected((int) ($selected['year'] ?? now()->year) === $year)>{{ $year }}</option>@endforeach</select></label>
                                <label>Triwulan<select name="quarter" required>@foreach ([1 => 'Triwulan I (Jan–Mar)', 2 => 'Triwulan II (Apr–Jun)', 3 => 'Triwulan III (Jul–Sep)', 4 => 'Triwulan IV (Okt–Des)'] as $quarter => $quarterLabel)<option value="{{ $quarter }}" @selected((int) ($selected['quarter'] ?? 1) === $quarter)>{{ $quarterLabel }}</option>@endforeach</select></label>
                            </div>
                            <button class="admin-report-preview-button" type="submit">Tampilkan</button>
                        </form>

                        <form class="admin-report-option report-summary" method="GET" action="{{ route('admin.reports.index') }}">
                            <input type="hidden" name="report_type" value="summary">
                            <span class="admin-report-option-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M7 3.5h7l4 4V20H7V3.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M14 3.5V8h4M10 12h5m-5 3h5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg></span>
                            <span class="admin-report-option-copy"><strong>Laporan Ringkasan</strong><small>Rekapitulasi pengajuan dalam satu tahun</small></span>
                            <div class="admin-report-filters">
                                <label>Tahun<select name="year" required>@foreach ($years as $year)<option value="{{ $year }}" @selected((int) ($selected['year'] ?? now()->year) === $year)>{{ $year }}</option>@endforeach</select></label>
                            </div>
                            <button class="admin-report-preview-button" type="submit">Tampilkan</button>
                        </form>
                    </div>
                </section>

                @if ($period && $statistics && $previewRows)
                    <section class="admin-report-preview-card" aria-labelledby="admin-report-preview-title">
                        <header class="admin-report-preview-heading">
                            <div><h2 id="admin-report-preview-title">{{ $period['name'] }}</h2><p>SILACEK · Perpustakaan UIN Siber Syekh Nurjati Cirebon</p><p>Periode {{ $period['label'] }} · Dibuat {{ now()->locale('id')->translatedFormat('d F Y, H:i') }}</p></div>
                            <form class="admin-report-export-actions" method="POST" action="{{ route('admin.reports.download') }}">
                                @csrf
                                <input type="hidden" name="report_type" value="{{ $period['type'] }}">
                                <input type="hidden" name="year" value="{{ $selected['year'] }}">
                                @if ($period['type'] === 'weekly')
                                    <input type="hidden" name="month" value="{{ $selected['month'] }}">
                                    <input type="hidden" name="week_start" value="{{ $selected['week_start'] }}">
                                @elseif ($period['type'] === 'monthly')
                                    <input type="hidden" name="quarter" value="{{ $selected['quarter'] }}">
                                @endif
                                <button type="submit" name="format" value="pdf">Unduh PDF</button>
                                <button type="submit" name="format" value="xlsx">Unduh Excel</button>
                            </form>
                        </header>
                        <p class="admin-report-summary-copy">Laporan ini merangkum aktivitas layanan pengecekan plagiarisme untuk periode {{ $period['label'] }}. Total terdapat {{ number_format($statistics['total']) }} pengajuan.</p>
                        <div class="admin-report-statistics">
                            <div><span>Total Pengajuan</span><strong>{{ number_format($statistics['total']) }}</strong></div>
                            <div><span>Menunggu</span><strong>{{ number_format($statistics['statuses']['menunggu']) }}</strong></div>
                            <div><span>Dokumen Sedang Diverifikasi</span><strong>{{ number_format($statistics['statuses']['diproses']) }}</strong></div>
                            <div><span>Selesai</span><strong>{{ number_format($statistics['statuses']['selesai']) }}</strong></div>
                            <div><span>Ditolak</span><strong>{{ number_format($statistics['statuses']['ditolak']) }}</strong></div>
                        </div>
                        <div class="admin-report-user-totals"><strong>Jenis Pengguna:</strong> Mahasiswa {{ number_format($statistics['users']['mahasiswa']) }} · Dosen {{ number_format($statistics['users']['dosen']) }} · Pegawai {{ number_format($statistics['users']['pegawai']) }}</div>
                        <div class="admin-submissions-scroll">
                            <table class="admin-submissions-table admin-report-details-table">
                                <thead><tr><th>No.</th><th>Nama Pengaju</th><th>NIM/NIP</th><th>Jenis Pengguna</th><th>Judul Karya Ilmiah</th><th>Tanggal Pengajuan</th><th>Status</th><th>Tanggal Pengiriman Hasil</th></tr></thead>
                                <tbody>
                                    @forelse ($previewRows as $row)
                                        <tr>
                                            <td>{{ $previewRows->firstItem() + $loop->index }}</td>
                                            <td>{{ $row->nama_lengkap }}</td>
                                            <td>{{ $row->nim_nip }}</td>
                                            <td>{{ match ($row->jenis_pengaju) { 'mahasiswa' => 'Mahasiswa', 'dosen' => 'Dosen', 'staff', 'staf', 'pegawai' => 'Pegawai', default => ucfirst($row->jenis_pengaju) } }}</td>
                                            <td>{{ $row->judul_karya }}</td>
                                            <td>{{ \Illuminate\Support\Carbon::parse($row->tanggal_pengajuan)->locale('id')->translatedFormat('d M Y') }}</td>
                                            <td>{{ match ($row->status) { 'menunggu' => 'Menunggu', 'diproses' => 'Dokumen Sedang Diverifikasi', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak', default => ucfirst($row->status) } }}</td>
                                            <td>{{ isset($row->hasil_email_sent_at) && $row->hasil_email_sent_at ? \Illuminate\Support\Carbon::parse($row->hasil_email_sent_at)->locale('id')->translatedFormat('d M Y, H:i') : '—' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="8" class="admin-report-empty-row">Tidak ada pengajuan pada periode ini.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        @include('admin.partials.table-pagination', ['paginator' => $previewRows, 'label' => 'Halaman rincian laporan'])
                        <p class="admin-report-conclusion">Rekapitulasi: {{ number_format($statistics['statuses']['selesai']) }} pengajuan selesai, {{ number_format($statistics['statuses']['menunggu']) }} menunggu, {{ number_format($statistics['statuses']['diproses']) }} sedang diverifikasi, dan {{ number_format($statistics['statuses']['ditolak']) }} ditolak.</p>
                    </section>
                @endif

                <section class="admin-report-history-card" aria-labelledby="admin-report-history-title">
                    <header class="admin-report-history-heading">
                        <div><h2 id="admin-report-history-title"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 2.5h7l3 3v12H5v-15Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M12 2.5v3h3M7.5 9h5M7.5 12h5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>Daftar Laporan</h2><p>Riwayat laporan yang benar-benar telah diunduh.</p></div>
                    </header>

                    @if ($reports->isEmpty())
                        <p class="admin-report-history-empty">Belum ada riwayat laporan. Unduh salah satu jenis laporan untuk mencatatnya di sini.</p>
                    @else
                        <div class="admin-submissions-scroll">
                            <table class="admin-submissions-table admin-report-history-table">
                                <thead>
                                    <tr>
                                        <th scope="col">No.</th>
                                        <th scope="col">Jenis Laporan</th>
                                        <th scope="col">Periode</th>
                                        <th scope="col">Tanggal Dibuat</th>
                                        <th scope="col">Dibuat Oleh</th>
                                        <th scope="col">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($reports as $report)
                                        <tr>
                                            <td>{{ $reports->firstItem() + $loop->index }}</td>
                                            <td><span class="admin-report-type-badge report-type-{{ $report->report_type }}">{{ match ($report->report_type) {
                                                'weekly' => 'Mingguan',
                                                'monthly' => 'Bulanan',
                                                default => 'Ringkasan Tahunan',
                                            } }}</span></td>
                                            <td>{{ match ($report->report_type) {
                                                'weekly', 'monthly' => $report->period_start && $report->period_end ? \Illuminate\Support\Carbon::parse($report->period_start)->locale('id')->translatedFormat('d F Y').' - '.\Illuminate\Support\Carbon::parse($report->period_end)->locale('id')->translatedFormat('d F Y') : 'Periode tidak tercatat',
                                                default => $report->period_start ? \Illuminate\Support\Carbon::parse($report->period_start)->format('Y') : 'Seluruh Data',
                                            } }}</td>
                                            <td>{{ \Illuminate\Support\Carbon::parse($report->created_at)->locale('id')->translatedFormat('d F Y, H:i') }}</td>
                                            <td>{{ $report->created_by }}</td>
                                            <td><div class="admin-report-history-actions">
                                                <form method="POST" action="{{ route('admin.reports.download') }}">
                                                    @csrf
                                                    <input type="hidden" name="report_history_id" value="{{ $report->id }}">
                                                    <button class="admin-report-history-download" name="format" value="pdf" type="submit">PDF</button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.reports.download') }}">
                                                    @csrf
                                                    <input type="hidden" name="report_history_id" value="{{ $report->id }}">
                                                    <button class="admin-report-history-download" name="format" value="xlsx" type="submit">Excel</button>
                                                </form>
                                            </div></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @include('admin.partials.table-pagination', ['paginator' => $reports, 'label' => 'Halaman daftar laporan'])
                    @endif
                </section>
            </div>
        </main>
    </div>
    <script>
        document.querySelectorAll('.report-weekly').forEach((form) => {
            const yearField = form.querySelector('[name="year"]');
            const monthField = form.querySelector('[name="month"]');
            const weekField = form.querySelector('[name="week_start"]');
            const updateWeeks = () => {
                const year = Number(yearField.value);
                const month = Number(monthField.value);
                const first = new Date(Date.UTC(year, month - 1, 1));
                const last = new Date(Date.UTC(year, month, 0));
                const firstWeekdayOffset = (first.getUTCDay() + 6) % 7;
                const cursor = new Date(first.getTime() - firstWeekdayOffset * 86400000);
                const dateLabel = new Intl.DateTimeFormat('id-ID', {
                    day: '2-digit',
                    month: 'long',
                    year: 'numeric',
                    timeZone: 'UTC',
                });
                const options = [new Option('Pilih minggu', '')];

                while (cursor <= last) {
                    const start = new Date(cursor);
                    const end = new Date(cursor.getTime() + 6 * 86400000);
                    const startValue = start.toISOString().slice(0, 10);
                    options.push(new Option(`${dateLabel.format(start)} - ${dateLabel.format(end)}`, startValue));
                    cursor.setUTCDate(cursor.getUTCDate() + 7);
                }

                weekField.replaceChildren(...options);
            };

            yearField.addEventListener('change', updateWeeks);
            monthField.addEventListener('change', updateWeeks);
        });
    </script>
</body>
</html>
