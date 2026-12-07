@extends('superadmin.layout', ['activePage' => 'dashboard'])

@section('title', 'Dashboard Superadmin')
@section('breadcrumb', 'Dashboard')

@section('content')
    <div class="superadmin-dashboard">
        <header class="admin-page-heading">
            <div>
                <h1>Dashboard Superadmin</h1>
                <p>Ringkasan akun Admin Perpustakaan dan aktivitas pengelolaannya.</p>
            </div>
        </header>

        <section class="superadmin-stats" aria-label="Ringkasan akun Admin">
            <article class="superadmin-stat-card">
                <span class="superadmin-stat-icon is-navy" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"><circle cx="9" cy="8" r="3.2" stroke="currentColor" stroke-width="1.6"/><path d="M2.8 19c.4-3.2 2.5-4.8 6.2-4.8 2.1 0 3.7.5 4.8 1.6M16.5 5.2a2.8 2.8 0 1 1 0 5.6M15.8 14.5c3.2 0 5 1.5 5.4 4.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                </span>
                <span class="superadmin-stat-copy"><span>Total Admin</span><strong>{{ number_format($adminStats['total']) }}</strong><small>Seluruh akun Admin</small></span>
            </article>
            <article class="superadmin-stat-card">
                <span class="superadmin-stat-icon is-teal" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="8.5" stroke="currentColor" stroke-width="1.6"/><path d="m8 12.2 2.5 2.5 5.5-5.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <span class="superadmin-stat-copy"><span>Admin Aktif</span><strong>{{ number_format($adminStats['active']) }}</strong><small>Akun dapat mengakses sistem</small></span>
            </article>
            <article class="superadmin-stat-card">
                <span class="superadmin-stat-icon is-muted" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="8.5" stroke="currentColor" stroke-width="1.6"/><path d="M8.8 8.8 15.2 15.2M15.2 8.8l-6.4 6.4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                </span>
                <span class="superadmin-stat-copy"><span>Admin Nonaktif</span><strong>{{ number_format($adminStats['inactive']) }}</strong><small>Akun sementara tidak dapat masuk</small></span>
            </article>
        </section>

        <section class="admin-submissions-card superadmin-activity-card" aria-labelledby="superadmin-activity-title">
            <header class="admin-submissions-heading">
                <div>
                    <h2 id="superadmin-activity-title">Aktivitas Terbaru</h2>
                    <p>Lima aktivitas terbaru pengelolaan akun Admin.</p>
                </div>
            </header>

            @if ($recentActivities->isEmpty())
                <div class="superadmin-activity-empty">
                    <span class="superadmin-empty-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="8.5" stroke="currentColor" stroke-width="1.5"/><path d="M12 7v5l3 2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                    <strong>Belum ada aktivitas tercatat</strong>
                    <span>Aktivitas pengelolaan Admin akan muncul di sini.</span>
                </div>
            @else
                <div class="admin-submissions-scroll">
                    <table class="admin-submissions-table superadmin-activity-table">
                        <thead>
                            <tr>
                                <th scope="col">Waktu</th>
                                <th scope="col">Superadmin</th>
                                <th scope="col">Jenis aktivitas</th>
                                <th scope="col">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentActivities as $activity)
                                <tr>
                                    <td class="superadmin-activity-time">{{ \Illuminate\Support\Carbon::parse($activity->created_at)->locale('id')->translatedFormat('d M Y, H:i') }}</td>
                                    <td><strong>{{ $activity->admin_name }}</strong></td>
                                    <td>
                                        <span class="superadmin-activity-type">
                                            {{ match ($activity->action) {
                                                'superadmin.admin.created' => 'Admin ditambahkan',
                                                'superadmin.admin.updated' => 'Admin diperbarui',
                                                'superadmin.admin.activated' => 'Akun diaktifkan',
                                                'superadmin.admin.deactivated' => 'Akun dinonaktifkan',
                                                'superadmin.admin.password_reset_requested' => 'Reset password',
                                                default => 'Pengelolaan Admin',
                                            } }}
                                        </span>
                                    </td>
                                    <td>{{ $activity->description }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

    </div>
@endsection
