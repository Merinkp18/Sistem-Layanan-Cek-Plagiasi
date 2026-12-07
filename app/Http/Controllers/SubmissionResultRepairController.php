<?php

namespace App\Http\Controllers;

use App\Services\ConfiguredEmailService;
use App\Services\SubmissionResultRepairService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class SubmissionResultRepairController extends Controller
{
    public function store(Request $request, int $submission, ConfiguredEmailService $emails): RedirectResponse
    {
        $role = $request->session()->get('actor_role');
        abort_unless(in_array($role, ['mahasiswa', 'dosen', 'staff'], true), 403);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ], [
            'reason.required' => 'Alasan permintaan perbaikan wajib diisi.',
            'reason.max' => 'Alasan permintaan perbaikan maksimal 2.000 karakter.',
        ]);
        $reason = trim($validated['reason']);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan permintaan perbaikan wajib diisi.']);
        }

        $repairRequestId = DB::transaction(function () use ($request, $submission, $role, $reason): int {
            $record = $this->ownedSubmissions($request)
                ->where('id_pengajuan', $submission)
                ->lockForUpdate()
                ->first();

            abort_if($record === null, 404);
            abort_unless(
                $record->status === 'selesai'
                    && is_string($record->file_hasil_cek)
                    && $record->file_hasil_cek !== ''
                    && Storage::disk('local')->exists($record->file_hasil_cek),
                409,
                'Permintaan perbaikan hanya dapat dibuat setelah hasil pengecekan tersedia.'
            );

            $hasActiveRequest = DB::table('submission_result_repair_requests')
                ->where('submission_id', $submission)
                ->whereIn('status', SubmissionResultRepairService::ACTIVE_STATUSES)
                ->lockForUpdate()
                ->exists();
            if ($hasActiveRequest) {
                throw ValidationException::withMessages([
                    'reason' => 'Masih ada permintaan perbaikan yang sedang diproses untuk pengajuan ini.',
                ]);
            }

            $now = now();
            $repairRequestId = DB::table('submission_result_repair_requests')->insertGetId([
                'submission_id' => $submission,
                'requester_role' => $role,
                'requester_identity' => (string) $record->nim_nip,
                'reason' => $reason,
                'status' => 'menunggu_diproses',
                'previous_result_path' => $record->file_hasil_cek,
                'requested_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->insertEvent($repairRequestId, $request, 'requested', $reason, $now);

            return (int) $repairRequestId;
        });

        $repairRequest = DB::table('submission_result_repair_requests')->where('id', $repairRequestId)->first();
        $record = DB::table('form_pengajuan')
            ->where('id_pengajuan', $submission)
            ->first(['nama_lengkap', 'email', 'judul_karya', 'jenis_pengaju', 'jenis_pengajuan']);
        $notificationQueued = $this->notifyApplicant($repairRequest, $record, $emails);

        return redirect()->route('pengecekan-saya.index')
            ->with('result_repair_status', 'Permintaan perbaikan hasil berhasil dikirim.')
            ->with('result_repair_email_warning', $notificationQueued ? null : 'Permintaan tersimpan, tetapi notifikasi email tidak dapat dimasukkan ke antrean.');
    }

    private function ownedSubmissions(Request $request): \Illuminate\Database\Query\Builder
    {
        $query = DB::table('form_pengajuan');
        if ($request->session()->get('actor_role') === 'staff') {
            return $query->where('id_registrasi', $request->session()->get('actor_id'));
        }

        $identity = $request->session()->get('actor_nim_nip');

        return is_string($identity) && $identity !== ''
            ? $query->where('nim_nip', $identity)
            : $query->whereRaw('1 = 0');
    }

    private function insertEvent(
        int $repairRequest,
        Request $request,
        string $action,
        ?string $note,
        mixed $createdAt
    ): void {
        DB::table('submission_result_repair_events')->insert([
            'repair_request_id' => $repairRequest,
            'actor_role' => $request->session()->get('actor_role', 'unknown'),
            'actor_id' => $request->session()->get('actor_id'),
            'actor_name' => $request->session()->get('actor_name', 'Pengaju'),
            'action' => $action,
            'note' => $note,
            'created_at' => $createdAt,
        ]);
    }

    private function notifyApplicant(
        object $repairRequest,
        object $submission,
        ConfiguredEmailService $emails,
        bool $replacementResult = false
    ): bool {
        if (! is_string($submission->email ?? null) || trim($submission->email) === '') {
            Log::warning('Notifikasi permintaan perbaikan tidak dapat dikirim karena email pengaju kosong.', [
                'repair_request_id' => $repairRequest->id,
                'submission_id' => $repairRequest->submission_id,
            ]);

            return false;
        }

        try {
            if ($replacementResult) {
                $emails->queue(
                    'result_replacement',
                    $submission->email,
                    [
                        'nama_pengaju' => $submission->nama_lengkap,
                        'nomor_pengajuan' => str_pad((string) $repairRequest->submission_id, 3, '0', STR_PAD_LEFT),
                        'jenis_pengajuan' => $submission->jenis_pengajuan ?: ucfirst($submission->jenis_pengaju),
                        'judul_karya' => $submission->judul_karya,
                    ],
                    'result-replacement:'.$repairRequest->submission_id.':repair:'.$repairRequest->id,
                    (int) $repairRequest->submission_id
                );

                return true;
            }

            $emails->queue(
                'result_repair_status',
                $submission->email,
                [
                    'nama_pengaju' => $submission->nama_lengkap,
                    'nomor_pengajuan' => str_pad((string) $repairRequest->submission_id, 3, '0', STR_PAD_LEFT),
                    'judul_karya' => $submission->judul_karya,
                    'status_perbaikan' => app(SubmissionResultRepairService::class)->statusLabel($repairRequest->status),
                    'alasan_perbaikan' => $repairRequest->reason,
                    'alasan_penolakan' => $repairRequest->rejection_reason ?? '',
                ],
                'result-repair-status:'.$repairRequest->id.':'.$repairRequest->status.':'.($repairRequest->updated_at ?? now()->toDateTimeString())
            );

            return true;
        } catch (Throwable $exception) {
            Log::warning('Notifikasi email permintaan perbaikan gagal dimasukkan ke antrean.', [
                'repair_request_id' => $repairRequest->id,
                'submission_id' => $repairRequest->submission_id,
                'exception' => $emails->redactCredentials($exception->getMessage()),
            ]);

            return false;
        }
    }

}
