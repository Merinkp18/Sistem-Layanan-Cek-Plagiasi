<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Superadmin') | SILACEK</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-page admin-dashboard-body">
    <div class="admin-shell">
        <aside class="admin-sidebar" id="superadmin-sidebar">
            <a class="admin-brand" href="{{ route('superadmin.dashboard') }}">
                <span class="admin-brand-name">SILACEK</span>
                <span class="admin-brand-caption">Pusat Pengecekan Akademik</span>
            </a>
            <x-sidebar-toggle target="superadmin-sidebar" />

            <p class="admin-nav-label">Ruang Superadmin</p>
            <nav class="admin-nav" aria-label="Navigasi Superadmin">
                <a class="admin-nav-link {{ ($activePage ?? '') === 'dashboard' ? 'is-active' : '' }}" href="{{ route('superadmin.dashboard') }}">
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="2.5" y="2.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.4"/><rect x="11.5" y="2.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.4"/><rect x="2.5" y="11.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.4"/><rect x="11.5" y="11.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.4"/></svg>
                    <span>Dashboard</span>
                </a>
                <a class="admin-nav-link {{ ($activePage ?? '') === 'admins' ? 'is-active' : '' }}" href="{{ route('superadmin.admins.index') }}">
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="7" cy="7" r="2.5" stroke="currentColor" stroke-width="1.4"/><path d="M2.5 16c.3-2.5 1.8-3.8 4.5-3.8 2.7 0 4.2 1.3 4.5 3.8M14 7h4M16 5v4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
                    <span>Kelola Admin</span>
                </a>
            </nav>

            <form class="admin-logout" method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M8 3H4v14h4M11 6l4 4-4 4M6 10h9" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>Keluar</button>
            </form>
        </aside>

        <main class="admin-content">
            <header class="admin-topbar">
                <x-sidebar-toggle target="superadmin-sidebar" />
                <nav class="admin-breadcrumb" aria-label="Breadcrumb">
                    <a href="{{ route('superadmin.dashboard') }}">Ruang Superadmin</a>
                    <span aria-hidden="true">›</span>
                    <strong aria-current="page">@yield('breadcrumb', 'Dashboard')</strong>
                </nav>
                <div class="admin-account">
                    <span class="admin-avatar">{{ mb_substr($actorName, 0, 1) }}</span>
                    <span><strong>{{ $actorName }}</strong><small>Superadmin</small></span>
                </div>
            </header>

            <div class="admin-main">
                @yield('content')
            </div>
        </main>
    </div>
</body>
</html>
