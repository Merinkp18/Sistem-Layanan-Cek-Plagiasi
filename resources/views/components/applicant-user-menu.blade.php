<div class="applicant-header-actions">
    <details class="applicant-notification-center">
        <summary aria-label="Notifikasi, {{ $applicantUnreadResultNotificationCount }} belum dibaca">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
            @if ($applicantUnreadResultNotificationCount > 0)
                <span class="applicant-notification-count">{{ $applicantUnreadResultNotificationCount > 99 ? '99+' : $applicantUnreadResultNotificationCount }}</span>
            @endif
        </summary>
        <div class="applicant-notification-dropdown">
            <header class="applicant-notification-heading">
                <div>
                    <strong>Notifikasi</strong>
                    <span>{{ $applicantUnreadResultNotificationCount }} belum dibaca</span>
                </div>
                @if ($applicantUnreadResultNotificationCount > 0)
                    <form method="POST" action="{{ route('pengecekan-saya.result-notifications.read-all') }}">
                        @csrf
                        <button type="submit">Baca semua</button>
                    </form>
                @endif
            </header>
            @if ($applicantResultNotifications->isNotEmpty())
                <div class="applicant-notification-list">
                    @foreach ($applicantResultNotifications as $notification)
                        @php($isUnread = $notification->result_notification_read_at === null)
                        <a class="applicant-notification-item {{ $isUnread ? 'is-unread' : 'is-read' }}" href="{{ route('pengecekan-saya.index', ['detail' => $notification->id_pengajuan]) }}" data-applicant-notification="{{ $notification->id_pengajuan }}">
                            @if ($isUnread)
                                <span class="applicant-notification-unread" aria-label="Belum dibaca"></span>
                            @else
                                <span class="applicant-notification-read" aria-label="Sudah dibaca"><svg viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="m3.5 8 3 3 6-6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                            @endif
                            <span class="applicant-notification-copy">
                                <strong>Hasil pengecekan tersedia</strong>
                                <span class="applicant-notification-title">“{{ $notification->judul_karya }}”</span>
                                <time datetime="{{ \Illuminate\Support\Carbon::parse($notification->tanggal_pengajuan)->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($notification->tanggal_pengajuan)->locale('id')->translatedFormat('d M Y') }}</time>
                                <span class="applicant-notification-state">{{ $isUnread ? 'Belum dibaca' : 'Sudah dibaca' }}</span>
                            </span>
                            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m7 4 6 6-6 6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </a>
                    @endforeach
                </div>
            @else
                <p class="applicant-notification-empty">Belum ada riwayat notifikasi.</p>
            @endif
        </div>
    </details>

    <details class="application-user-menu">
        <summary class="application-user" aria-label="Menu akun">
            <span class="user-avatar" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.2" fill="currentColor"/><path d="M5 20c.4-3.6 2.8-5.5 7-5.5s6.6 1.9 7 5.5H5Z" fill="currentColor"/></svg></span>
            <span>{{ session('actor_name') }}</span>
            <svg class="user-chevron" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="m4 6 4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </summary>
        <nav class="application-user-dropdown" aria-label="Menu akun">
            <a href="{{ route('dashboard') }}">Dashboard</a>
            <a href="{{ route('pengecekan-saya.index') }}">Pengecekan Saya</a>
            <a href="{{ route('profile.edit') }}">Profil</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit">Keluar</button>
            </form>
        </nav>
    </details>
</div>
