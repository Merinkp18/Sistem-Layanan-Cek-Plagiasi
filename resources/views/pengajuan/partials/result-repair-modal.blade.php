@if ($submission->result_available ?? false)
    @php
        $hasActiveRepair = $submission->has_active_result_repair ?? false;
    @endphp
    @if (! $hasActiveRepair)
        <dialog class="result-repair-modal" id="result-repair-modal-{{ $submission->id_pengajuan }}" aria-labelledby="result-repair-modal-title-{{ $submission->id_pengajuan }}" data-result-repair-modal @if ($errors->has('reason') && (int) old('submission_id') === (int) $submission->id_pengajuan) open @endif>
            <header>
                <div>
                    <span>Pengajuan #{{ $submission->queue_number ?? str_pad((string) $submission->id_pengajuan, 3, '0', STR_PAD_LEFT) }}</span>
                    <h2 id="result-repair-modal-title-{{ $submission->id_pengajuan }}">Ajukan Perbaikan Hasil</h2>
                </div>
                <button class="modal-close" type="button" aria-label="Tutup formulir" data-result-repair-close>&times;</button>
            </header>
            <form method="POST" action="{{ route('pengecekan-saya.result-repairs.store', $submission->id_pengajuan) }}">
                @csrf
                <input type="hidden" name="submission_id" value="{{ $submission->id_pengajuan }}">
                <p>Jelaskan bagian dokumen hasil yang perlu diperbaiki. Permintaan ini tidak mengulang proses pengecekan.</p>
                <label for="result-repair-reason-{{ $submission->id_pengajuan }}">Alasan permintaan <span>*</span></label>
                <textarea id="result-repair-reason-{{ $submission->id_pengajuan }}" name="reason" rows="5" maxlength="2000" required>{{ old('reason') }}</textarea>
                @error('reason') <span class="field-error">{{ $message }}</span> @enderror
                <div class="result-repair-modal-actions">
                    <button class="secondary-button" type="button" data-result-repair-close>Batal</button>
                    <button class="submit-button" type="submit">Kirim Permintaan</button>
                </div>
            </form>
        </dialog>
    @endif
@endif
