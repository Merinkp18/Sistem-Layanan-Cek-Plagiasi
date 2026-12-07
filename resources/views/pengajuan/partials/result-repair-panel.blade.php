@php
    $repairRequests = $submission->result_repair_requests ?? collect();
    $hasActiveRepair = $submission->has_active_result_repair ?? false;
@endphp

<section class="result-repair-panel" aria-labelledby="result-repair-title-{{ $submission->id_pengajuan }}">
    <header>
        <div>
            <h3 id="result-repair-title-{{ $submission->id_pengajuan }}">Permintaan Perbaikan Hasil</h3>
            @if ($repairRequests->isEmpty() && ! $hasActiveRepair)
                <p class="result-repair-intro">Belum ada permintaan perbaikan untuk hasil ini.</p>
            @elseif ($hasActiveRepair)
                <p class="result-repair-intro">Permintaan perbaikan Anda sedang diproses Admin.</p>
            @endif
        </div>
        @if (! $hasActiveRepair)
            <button class="result-repair-open" type="button" data-result-repair-open="result-repair-modal-{{ $submission->id_pengajuan }}">
                <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M11.5 3.5H5.25A1.75 1.75 0 0 0 3.5 5.25v9.5c0 .97.78 1.75 1.75 1.75h9.5c.97 0 1.75-.78 1.75-1.75V9.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><path d="m9 11 1-.2 6.7-6.7a1.4 1.4 0 0 0-2-2L8 8.8 7.5 12 9 11Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Ajukan Perbaikan Hasil
            </button>
        @endif
    </header>

    @if ($repairRequests->isNotEmpty())
        <div class="result-repair-history">
            @foreach ($repairRequests as $repairRequest)
                <article class="result-repair-entry">
                    <div class="result-repair-entry-heading">
                        <span class="repair-status repair-status-{{ $repairRequest->status }}">{{ $repairRequest->status_label }}</span>
                        <time datetime="{{ $repairRequest->requested_at }}">{{ \Illuminate\Support\Carbon::parse($repairRequest->requested_at)->locale('id')->translatedFormat('d F Y, H:i') }}</time>
                    </div>
                    <p><strong>Alasan Anda:</strong> {{ $repairRequest->reason }}</p>
                    @if ($repairRequest->rejection_reason)
                        <p class="result-repair-rejection"><strong>Alasan penolakan:</strong> {{ $repairRequest->rejection_reason }}</p>
                    @endif
                    @if ($repairRequest->status === 'selesai')
                        <p class="result-repair-complete-note">Hasil terbaru tersedia melalui tombol Unduh Hasil Pengecekan di atas.</p>
                    @endif
                    @if ($repairRequest->events->isNotEmpty())
                        <ol class="result-repair-timeline">
                            @foreach ($repairRequest->events as $event)
                                <li>
                                    <span>{{ $event->action_label }}</span>
                                    <small>{{ $event->actor_name }} · {{ \Illuminate\Support\Carbon::parse($event->created_at)->locale('id')->translatedFormat('d F Y, H:i') }}</small>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </article>
            @endforeach
        </div>
    @endif

    <aside class="result-repair-note" role="note">
        <span class="result-repair-note-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="8" fill="currentColor"/><path d="M10 8.2v5M10 5.6v.2" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/></svg></span>
        <p><strong>Catatan:</strong> Gunakan fitur ini hanya jika dokumen hasil pengecekan yang dikirim tidak sesuai.</p>
    </aside>
</section>
