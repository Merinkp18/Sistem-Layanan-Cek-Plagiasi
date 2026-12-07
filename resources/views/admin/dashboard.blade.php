<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Dashboard Admin | SILACEK</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-page admin-dashboard-body">
    <div class="admin-shell">
        <aside class="admin-sidebar" id="admin-sidebar">
            <a class="admin-brand" href="{{ route('dashboard') }}">
                <span class="admin-brand-name">SILACEK</span>
                <span class="admin-brand-caption">Pusat Pengecekan Akademik</span>
            </a>
            <x-sidebar-toggle target="admin-sidebar" />

            <p class="admin-nav-label">Ruang Admin</p>
            <nav class="admin-nav" aria-label="Navigasi admin">
                <a class="admin-nav-link is-active" href="{{ route('dashboard') }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="2.5" y="2.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.4"/><rect x="11.5" y="2.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.4"/><rect x="2.5" y="11.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.4"/><rect x="11.5" y="11.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.4"/></svg><span>Dashboard</span></a>
                <a class="admin-nav-link" href="{{ route('admin.submissions.index') }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 2.5h7l3 3v12H5v-15Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M12 2.5v3h3M7.5 9h5M7.5 12h5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg><span>Pengajuan</span><span class="admin-nav-count">{{ $pendingSubmissions }}</span></a>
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

            <div class="admin-main">
                <header class="admin-page-heading">
                    <div><h1>Dashboard admin</h1><p>Ringkasan status dan pengajuan terbaru layanan akademik.</p></div>
                    <div class="admin-dashboard-actions">
                        <a class="admin-dashboard-refresh" href="{{ route('dashboard') }}" aria-label="Refresh dashboard" title="Muat ulang data dashboard" style="display:inline-flex;flex-direction:row;align-items:center;gap:7px;white-space:nowrap">
                            <svg width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true" style="display:block;flex:0 0 16px;width:16px;height:16px;max-width:16px;max-height:16px"><path d="M16.5 6.5A7 7 0 0 0 4 5L2.5 7M2.5 7V3.5M2.5 7H6M3.5 13.5A7 7 0 0 0 16 15l1.5-2M17.5 13v3.5M17.5 13H14" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            <span>Refresh</span>
                        </a>
                        <a class="admin-export" href="{{ route('admin.dashboard.export', request()->query()) }}"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M10 12V3m0 0L6.5 6.5M10 3l3.5 3.5M4 12.5v4h12v-4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>Ekspor ringkasan</a>
                    </div>
                </header>

                @if ($unreadRepairRequests->isNotEmpty())
                    <section class="admin-repair-notifications" aria-labelledby="admin-repair-notifications-title">
                        <header>
                            <h2 id="admin-repair-notifications-title">Permintaan Perbaikan Hasil</h2>
                            <span>{{ $unreadRepairRequestCount }} belum dibaca</span>
                        </header>
                        <ul>
                            @foreach ($unreadRepairRequests as $repairRequest)
                                <li>
                                    <a href="{{ route('admin.submissions.show', $repairRequest->submission_id) }}">
                                        <span class="admin-repair-notification-badge">Baru</span>
                                        <span class="admin-repair-notification-copy">
                                            <strong>{{ $repairRequest->nama_lengkap }} mengajukan perbaikan hasil</strong>
                                            <span>{{ $repairRequest->judul_karya }} · {{ ucfirst($repairRequest->jenis_pengaju) }}</span>
                                            <time datetime="{{ \Illuminate\Support\Carbon::parse($repairRequest->requested_at)->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($repairRequest->requested_at)->locale('id')->translatedFormat('d M Y, H:i') }}</time>
                                        </span>
                                        <span class="admin-repair-notification-arrow" aria-hidden="true">→</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section class="admin-metrics" aria-label="Ringkasan pengajuan">
                    <article class="admin-metric"><div class="admin-metric-label"><span>Total pengajuan</span><span class="metric-icon metric-icon-blue"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 2.5h7l3 3v12H5v-15Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M12 2.5v3h3M7.5 9h5M7.5 12h5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg></span></div><strong>{{ number_format($totalSubmissions) }}</strong><span class="admin-metric-foot">seluruh pengajuan tersimpan</span></article>
                    <article class="admin-metric"><div class="admin-metric-label"><span>Menunggu konfirmasi</span><span class="metric-icon metric-icon-amber"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="10" cy="10" r="7" stroke="currentColor" stroke-width="1.4"/><path d="M10 6v4l2.5 1.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg></span></div><strong>{{ number_format($pendingSubmissions) }}</strong><span class="admin-metric-foot">pengajuan menunggu</span></article>
                    <article class="admin-metric"><div class="admin-metric-label"><span>Dokumen diverifikasi</span><span class="metric-icon metric-icon-blue"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M4 10a6 6 0 0 1 10-4l1.5 1.5M16 4v3.5h-3.5M16 10a6 6 0 0 1-10 4L4.5 12.5M4 16v-3.5h3.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg></span></div><strong>{{ number_format($processingSubmissions) }}</strong><span class="admin-metric-foot">Dokumen Sedang Diverifikasi</span></article>
                    <article class="admin-metric"><div class="admin-metric-label"><span>Selesai</span><span class="metric-icon metric-icon-teal"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="10" cy="10" r="7" stroke="currentColor" stroke-width="1.4"/><path d="m6.7 10 2.2 2.2 4.4-4.4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span></div><strong>{{ number_format($completedSubmissions) }}</strong><span class="admin-metric-foot">hasil pengecekan selesai</span></article>
                </section>

                <section class="admin-charts" aria-label="Statistik pengajuan">
                    <article class="admin-chart-card">
                        <header class="admin-chart-heading">
                            <div><h2>Pengajuan menurut role</h2><p>Seluruh data · {{ number_format($totalSubmissions) }} pengajuan</p></div>
                        </header>
                        <div class="admin-role-chart">
                            @foreach ($roleRows as $role)
                                <div class="admin-role-row">
                                    <span>{{ $role['label'] }}</span>
                                    <svg viewBox="0 0 100 12" preserveAspectRatio="none" role="img" aria-label="{{ $role['label'] }} {{ $role['total'] }} pengajuan">
                                        <rect class="admin-role-chart-track" width="100" height="12" rx="4"/>
                                        <rect width="{{ $role['bar_percentage'] }}" height="12" rx="4" fill="{{ $loop->first ? '#294d78' : ($loop->last ? '#3cafa3' : '#7c9dc0') }}"/>
                                    </svg>
                                    <strong>{{ number_format($role['total']) }}<small>{{ $role['percentage'] }}%</small></strong>
                                </div>
                            @endforeach
                        </div>
                        <p class="admin-chart-foot">Distribusi seluruh pengajuan tersimpan berdasarkan jenis pengaju.</p>
                    </article>

                    <article class="admin-chart-card">
                        <header class="admin-chart-heading">
                            <div><h2>Tren pengajuan</h2><p>Pengajuan per hari · 7 hari terakhir</p></div>
                            <span class="admin-chart-tag">Harian</span>
                        </header>
                        <div class="admin-trend-chart">
                            <svg viewBox="0 0 700 145" preserveAspectRatio="none" role="img" aria-label="Grafik tren pengajuan per hari selama 7 hari terakhir">
                                <line x1="30" y1="22" x2="690" y2="22"/><line x1="30" y1="58" x2="690" y2="58"/><line x1="30" y1="94" x2="690" y2="94"/><line x1="30" y1="122" x2="690" y2="122"/>
                                @php $slotWidth = 660 / max($trendRows->count(), 1); $barWidth = min(40, $slotWidth * 0.48); @endphp
                                @foreach ($trendRows as $index => $day)
                                    @php $barHeight = $day['total'] > 0 ? max(5, (72 * $day['total']) / $maxDailyTotal) : 2; $barX = 30 + ($index * $slotWidth) + (($slotWidth - $barWidth) / 2); $barY = 122 - $barHeight; @endphp
                                    <rect x="{{ $barX }}" y="{{ $barY }}" width="{{ $barWidth }}" height="{{ $barHeight }}" rx="3" class="admin-trend-bar {{ $day['is_today'] ? 'is-today' : '' }}"/>
                                    @if ($day['total'] > 0)<text x="{{ $barX + ($barWidth / 2) }}" y="{{ max(14, $barY - 5) }}" text-anchor="middle">{{ $day['total'] }}</text>@endif
                                    <text x="{{ $barX + ($barWidth / 2) }}" y="140" text-anchor="middle">{{ $day['label'] }}</text>
                                @endforeach
                            </svg>
                        </div>
                        <p class="admin-chart-foot">Puncak pengajuan harian: {{ number_format($trendRows->max('total') ?? 0) }} pengajuan.</p>
                    </article>
                </section>

                <section class="admin-submissions-card" id="pengajuan" aria-labelledby="admin-submissions-title">
                    <header class="admin-submissions-heading">
                        <div>
                            <h2 id="admin-submissions-title">Daftar Pengajuan</h2>
                            <p>
                                @if ($latestSubmissions->isNotEmpty())
                                    {{ \Illuminate\Support\Carbon::parse($latestSubmissions->last()->tanggal_pengajuan)->locale('id')->translatedFormat('d M Y') }}
                                    @if (! \Illuminate\Support\Carbon::parse($latestSubmissions->last()->tanggal_pengajuan)->isSameDay(\Illuminate\Support\Carbon::parse($latestSubmissions->first()->tanggal_pengajuan)))
                                        – {{ \Illuminate\Support\Carbon::parse($latestSubmissions->first()->tanggal_pengajuan)->locale('id')->translatedFormat('d M Y') }}
                                    @endif
                                    ·
                                @endif
                                {{ $latestSubmissions->count() }} pengajuan terbaru dari {{ number_format($allSubmissionsCount) }} pengajuan tersimpan
                            </p>
                        </div>
                        <a class="admin-submissions-all" href="{{ route('admin.submissions.index') }}">Lihat semua pengajuan <span aria-hidden="true">→</span></a>
                    </header>

                    @if ($latestSubmissions->isEmpty())
                        <p class="admin-submissions-empty">Belum ada pengajuan yang tersimpan.</p>
                    @else
                        <div class="admin-submissions-scroll">
                            <table class="admin-submissions-table">
                                <thead>
                                    <tr>
                                        <th scope="col">No.</th>
                                        <th scope="col">Pengaju</th>
                                        <th scope="col">Role</th>
                                        <th scope="col">Tanggal</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($latestSubmissions as $submission)
                                        <tr>
                                            <td>{{ $submission->row_number }}</td>
                                            <td>{{ $submission->nama_lengkap }}</td>
                                            <td>{{ match ($submission->jenis_pengaju) {
                                                'mahasiswa' => 'Mahasiswa',
                                                'dosen' => 'Dosen',
                                                'staff' => 'Staf',
                                                default => ucfirst($submission->jenis_pengaju),
                                            } }}</td>
                                            <td>{{ \Illuminate\Support\Carbon::parse($submission->tanggal_pengajuan)->locale('id')->translatedFormat('d M Y') }}</td>
                                            <td><span class="admin-submission-status status-{{ $submission->status }}">{{ match ($submission->status) {
                                                'menunggu' => 'Menunggu konfirmasi',
                                                'diproses' => 'Dokumen Sedang Diverifikasi',
                                                'selesai' => 'Selesai',
                                                'ditolak' => 'Ditolak',
                                                default => ucfirst($submission->status),
                                            } }}</span></td>
                                            <td><a class="admin-submission-detail" href="{{ route('admin.submissions.show', $submission->id_pengajuan) }}">Detail <span aria-hidden="true">→</span></a></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @include('admin.partials.table-pagination', ['paginator' => $latestSubmissions, 'label' => 'Halaman pengajuan terbaru'])
                    @endif
                </section>
            </div>
        </main>
    </div>
</body>
</html>