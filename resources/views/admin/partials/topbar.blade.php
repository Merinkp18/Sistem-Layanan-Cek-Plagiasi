@php
    $currentRoute = request()->route()?->getName();
    $breadcrumbs = match ($currentRoute) {
        'dashboard' => [['label' => 'Dashboard']],
        'admin.submissions.index' => [['label' => 'Pengajuan']],
        'admin.submissions.show' => [
            ['label' => 'Pengajuan', 'url' => route('admin.submissions.index')],
            ['label' => 'Detail Pengajuan'],
        ],
        'admin.results.index' => [['label' => 'Arsip Hasil']],
        'admin.reports.index' => [['label' => 'Laporan']],
        'admin.users.index' => [['label' => 'Kelola Pengguna']],
        'admin.email.index' => [['label' => 'Konfigurasi Email']],
        default => [['label' => 'Pengaturan']],
    };
@endphp

<header class="admin-topbar">
    <x-sidebar-toggle target="admin-sidebar" />
    <nav class="admin-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('dashboard') }}">Ruang admin</a>
        @foreach ($breadcrumbs as $breadcrumb)
            <span aria-hidden="true">›</span>
            @if (isset($breadcrumb['url']))
                <a href="{{ $breadcrumb['url'] }}">{{ $breadcrumb['label'] }}</a>
            @else
                <strong aria-current="page">{{ $breadcrumb['label'] }}</strong>
            @endif
        @endforeach
    </nav>
    <div class="admin-account">
        <span class="admin-avatar">{{ mb_substr($adminName, 0, 1) }}</span>
        <span><strong>{{ $adminName }}</strong><small>Administrator</small></span>
        <svg viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="m4 6 4 4 4-4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </div>
</header>
