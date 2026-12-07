@props(['active' => 'dashboard'])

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
        <a class="sidebar-link {{ $active === 'dashboard' ? 'is-active' : '' }}" href="{{ route('dashboard') }}" aria-label="Dashboard" title="Dashboard" @if ($active === 'dashboard') aria-current="page" @endif><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="2.5" y="2.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.5"/><rect x="11.5" y="2.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.5"/><rect x="2.5" y="11.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.5"/><rect x="11.5" y="11.5" width="6" height="6" rx="1" stroke="currentColor" stroke-width="1.5"/></svg><span>Dashboard</span></a>
        <a class="sidebar-link {{ $active === 'checking' ? 'is-active' : '' }}" href="{{ route('pengecekan-saya.index') }}" aria-label="Pengecekan Saya" title="Pengecekan Saya" @if ($active === 'checking') aria-current="page" @endif><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" stroke="currentColor" stroke-width="1.5"/><path d="m13 13 4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg><span>Pengecekan Saya</span></a>
        <a class="sidebar-link {{ $active === 'profile' ? 'is-active' : '' }}" href="{{ route('profile.edit') }}" aria-label="Profil" title="Profil" @if ($active === 'profile') aria-current="page" @endif><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="10" cy="6" r="3" stroke="currentColor" stroke-width="1.5"/><path d="M4 17c.4-3.1 2.4-4.8 6-4.8s5.6 1.7 6 4.8H4Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg><span>Profil</span></a>
    </nav>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="sidebar-logout" type="submit" aria-label="Keluar" title="Keluar"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M8 3H4v14h4M11 6l4 4-4 4M6 10h9" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Keluar</span></button>
    </form>
</aside>
