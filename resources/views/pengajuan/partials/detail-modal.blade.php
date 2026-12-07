@php
    $queueNumber = $submission->queue_number ?? str_pad((string) $submission->id_pengajuan, 3, '0', STR_PAD_LEFT);
    $submittedDate = $submission->submitted_date ?? \Illuminate\Support\Carbon::parse($submission->tanggal_pengajuan)->locale('id')->translatedFormat('d F Y');
    $statusLabel = match ($submission->status) {
        'diproses' => 'Dokumen Sedang Diverifikasi',
        'selesai' => 'Selesai',
        'ditolak' => 'Ditolak',
        default => 'Menunggu',
    };
    $resultPath = $submission->file_hasil_cek ?? null;
    $resultAvailable = $submission->result_available
        ?? ($submission->status === 'selesai'
            && is_string($resultPath)
            && $resultPath !== ''
            && \Illuminate\Support\Facades\Storage::disk('local')->exists($resultPath));
    $documents = $submission->documents ?? null;

    if ($documents === null) {
        $documentFiles = [
            ['label' => 'File Karya Ilmiah', 'field' => 'file_karya', 'path' => $submission->file_karya ?? null],
        ];
        $hasSupportingDocument = $submission->jenis_pengaju !== 'mahasiswa'
            || $submission->jenis_pengajuan === 'skripsi'
            || (! in_array($submission->jenis_pengajuan, ['proposal', 'skripsi'], true)
                && is_string($submission->file_sk ?? null)
                && $submission->file_sk !== '');

        if ($hasSupportingDocument) {
            $documentFiles[] = [
                'label' => $submission->jenis_pengaju === 'mahasiswa' ? 'SK' : 'File Pendukung Penelitian',
                'field' => 'file_sk',
                'path' => $submission->file_sk ?? null,
            ];
        }

        $documents = collect($documentFiles)
            ->filter(fn (array $file): bool => is_string($file['path']) && $file['path'] !== '')
            ->map(fn (array $file): array => [...$file, 'name' => basename($file['path'])])
            ->values();
    }

    $documents = collect($documents)->whereIn('field', ['file_karya', 'file_sk'])->values();
@endphp

<dialog class="submission-detail-modal" id="submission-detail-{{ $submission->id_pengajuan }}" aria-labelledby="submission-detail-title-{{ $submission->id_pengajuan }}" data-submission-detail-modal @if ($autoOpen ?? false)open @endif>
    <header class="submission-detail-modal-header">
        <div>
            <span class="submission-detail-kicker">Pengajuan #{{ $queueNumber }}</span>
            <h2 id="submission-detail-title-{{ $submission->id_pengajuan }}">Detail Pengajuan</h2>
            <p>{{ $submission->judul_karya }}</p>
        </div>
        <button class="modal-close" type="button" aria-label="Tutup detail pengajuan" data-submission-detail-close>&times;</button>
    </header>

    <div class="submission-detail-modal-body">
        <section class="submission-detail-section" aria-labelledby="submission-applicant-title-{{ $submission->id_pengajuan }}">
            <h3 id="submission-applicant-title-{{ $submission->id_pengajuan }}">Data Pengaju</h3>
            <dl class="submission-detail-grid">
                <div><dt>Nama Lengkap</dt><dd>{{ $submission->nama_lengkap }}</dd></div>
                <div><dt>NIM / NIP</dt><dd>{{ $submission->nim_nip }}</dd></div>
                <div><dt>Email</dt><dd>{{ $submission->email }}</dd></div>
                <div><dt>Nomor Handphone</dt><dd>{{ $submission->no_hp }}</dd></div>
                <div><dt>Jurusan</dt><dd>{{ $submission->jurusan ?: '-' }}</dd></div>
                <div><dt>Jenis Pengaju</dt><dd>{{ ucfirst($submission->jenis_pengaju) }}</dd></div>
                @if ($submission->jenis_pengaju === 'mahasiswa')
                    <div><dt>Jenis Karya Ilmiah</dt><dd>{{ $submission->jenis_pengajuan_label }}</dd></div>
                @endif
                <div><dt>Tanggal Pengajuan</dt><dd>{{ $submittedDate }}</dd></div>
                <div><dt>Status</dt><dd><span class="checking-status status-{{ $submission->status }}">{{ $statusLabel }}</span></dd></div>
            </dl>
        </section>

        <section class="submission-detail-section" aria-labelledby="submission-documents-title-{{ $submission->id_pengajuan }}">
            <h3 id="submission-documents-title-{{ $submission->id_pengajuan }}">Dokumen</h3>
            <div class="detail-file-list">
                @foreach ($documents as $document)
                    <div class="detail-file-row">
                        <div class="detail-file-label">
                            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 2.5h7l3 3v12H5v-15Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M12 2.5v3h3M7.5 9h5M7.5 12h5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
                            <div><span>{{ $document['label'] }}</span><strong title="{{ $document['name'] }}">{{ $document['name'] }}</strong></div>
                        </div>
                        <a class="detail-file-download" href="{{ route('pengecekan-saya.file', [$submission->id_pengajuan, $document['field']]) }}">Unduh</a>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="submission-detail-section submission-detail-result" aria-labelledby="submission-result-title-{{ $submission->id_pengajuan }}">
            <h3 id="submission-result-title-{{ $submission->id_pengajuan }}">Hasil Pengecekan</h3>
            @if ($resultAvailable)
                <p>Hasil pengecekan telah tersedia.</p>
                <a class="submission-result-download" href="{{ route('pengecekan-saya.file', [$submission->id_pengajuan, 'file_hasil_cek']) }}">Unduh Hasil Pengecekan</a>
                @include('pengajuan.partials.result-repair-panel', ['submission' => $submission])
            @elseif ($submission->status === 'ditolak')
                <p>Pengajuan ditolak.</p>
                @if ($submission->alasan_penolakan)
                    <p class="submission-detail-result-note">{{ $submission->alasan_penolakan }}</p>
                @endif
            @else
                <p>Hasil pengecekan belum tersedia. Silakan cek kembali setelah proses selesai.</p>
            @endif
        </section>
    </div>

    <footer class="submission-detail-modal-footer">
        <button class="secondary-button" type="button" data-submission-detail-close>Tutup</button>
    </footer>
</dialog>
