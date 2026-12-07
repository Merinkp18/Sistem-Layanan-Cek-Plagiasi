<?php

namespace App\Http\Controllers;

use App\Rules\SupportedDocument;
use App\Services\ConfiguredEmailService;
use App\Services\ApplicantProfileService;
use App\Services\SubmissionResultRepairService;
use App\Services\UploadedFileMalwareScanner;
use App\Support\SubmissionDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class SubmissionController extends Controller
{
    public function index(Request $request, SubmissionResultRepairService $resultRepairs): View
    {
        abort_unless($request->session()->get('actor_role') !== 'admin', 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', \Illuminate\Validation\Rule::in(['menunggu', 'diproses', 'selesai', 'ditolak'])],
            'detail' => ['nullable', 'integer', 'min:1'],
        ]);
        $openSubmissionId = $filters['detail'] ?? null;
        unset($filters['detail']);
        $createdAtColumn = Schema::hasColumn('form_pengajuan', 'created_at')
            ? 'created_at'
            : 'tanggal_pengajuan';
        $query = $this->ownedSubmissions($request);
        if (isset($filters['search']) && trim($filters['search']) !== '') {
            $search = trim($filters['search']);
            $query->where(function (Builder $query) use ($search): void {
                $query->where('nama_lengkap', 'like', '%'.$search.'%')
                    ->orWhere('nim_nip', 'like', '%'.$search.'%')
                    ->orWhere('judul_karya', 'like', '%'.$search.'%');
            });
        }
        if (isset($filters['date']) && $filters['date'] !== '') {
            $query->whereDate('tanggal_pengajuan', $filters['date']);
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        $submissions = $query
            ->orderByDesc($createdAtColumn)
            ->orderByDesc('id_pengajuan')
            ->paginate(10)
            ->withQueryString();

        $rowNumber = (($submissions->currentPage() - 1) * $submissions->perPage()) + 1;
        foreach ($submissions as $submission) {
            $submission->row_number = $rowNumber++;
        }

        $this->decorateSubmissions($submissions);
        $resultRepairs->attachToSubmissions($submissions);

        $openSubmission = null;
        if ($openSubmissionId !== null) {
            $openSubmission = $this->ownedSubmissions($request)
                ->where('id_pengajuan', $openSubmissionId)
                ->firstOrFail();
            $this->decorateSubmissions(collect([$openSubmission]));
            $resultRepairs->attachToSubmissions([$openSubmission]);

            if ($openSubmission->result_available && Schema::hasColumn('form_pengajuan', 'result_notification_read_at')) {
                DB::table('form_pengajuan')
                    ->where('id_pengajuan', $openSubmissionId)
                    ->whereNull('result_notification_read_at')
                    ->update(['result_notification_read_at' => now()]);
            }
        }

        return view('pengajuan.mine', [
            'submissions' => $submissions,
            'filters' => $filters,
            'openSubmission' => $openSubmission,
        ]);
    }

    private function decorateSubmissions($submissions): void
    {
        foreach ($submissions as $submission) {
            $submission->queue_number = str_pad((string) $submission->id_pengajuan, 3, '0', STR_PAD_LEFT);
            $submission->submitted_date = Carbon::parse($submission->tanggal_pengajuan)
                ->locale('id')
                ->translatedFormat('d F Y');
            $resultPath = $submission->file_hasil_cek;
            $submission->result_available = $submission->status === 'selesai'
                && is_string($resultPath)
                && $resultPath !== ''
                && Storage::disk('local')->exists($resultPath);
            $submission->status_label = match ($submission->status) {
                'diproses' => 'Dokumen Sedang Diverifikasi',
                'selesai' => 'Selesai',
                'ditolak' => 'Ditolak',
                default => 'Menunggu',
            };
            $submission->jenis_pengajuan_label = $this->submissionTypeLabel($submission->jenis_pengajuan);
            $submission->documents = $this->submissionDocuments($submission);
        }
    }

    private function submissionDocuments(object $submission): \Illuminate\Support\Collection
    {
        $documents = [
            ['label' => 'File Karya Ilmiah', 'field' => 'file_karya', 'path' => $submission->file_karya],
        ];
        $hasSupportingDocument = $submission->jenis_pengaju !== 'mahasiswa'
            || $submission->jenis_pengajuan === 'skripsi'
            || (! in_array($submission->jenis_pengajuan, ['proposal', 'skripsi'], true)
                && is_string($submission->file_sk)
                && $submission->file_sk !== '');

        if ($hasSupportingDocument) {
            $documents[] = [
                'label' => $submission->jenis_pengaju === 'mahasiswa' ? 'SK' : 'File Pendukung Penelitian',
                'field' => 'file_sk',
                'path' => $submission->file_sk,
            ];
        }

        return collect([
            ...$documents,
            ['label' => 'Bukti Instagram Perpustakaan', 'field' => 'ss_ig_perpus', 'path' => $submission->ss_ig_perpus],
            ['label' => 'Bukti Instagram Cinta Pustaka', 'field' => 'ss_ig_cinta_pustaka', 'path' => $submission->ss_ig_cinta_pustaka],
            ['label' => 'Bukti TikTok Cinta Pustaka', 'field' => 'ss_tiktok_cinta_pustaka', 'path' => $submission->ss_tiktok_cinta_pustaka],
        ])->filter(fn (array $file): bool => is_string($file['path']) && $file['path'] !== '')
            ->map(fn (array $file): array => [...$file, 'name' => basename($file['path'])])
            ->values();
    }

    public function download(Request $request, int $submission, string $file, SubmissionDocument $documents)
    {
        abort_unless($request->session()->get('actor_role') !== 'admin', 403);

        abort_unless(in_array($file, [
            'file_karya',
            'file_sk',
            'ss_ig_perpus',
            'ss_ig_cinta_pustaka',
            'ss_tiktok_cinta_pustaka',
            'file_hasil_cek',
        ], true), 404);

        $record = $this->ownedSubmissions($request)
            ->where('id_pengajuan', $submission)
            ->firstOrFail();
        $path = $record->{$file};

        abort_unless(is_string($path) && Storage::disk('local')->exists($path), 404);

        if (
            $file === 'file_hasil_cek'
            && in_array($request->session()->get('actor_role'), ['mahasiswa', 'dosen', 'staff'], true)
            && $record->status === 'selesai'
        ) {
            DB::table('form_pengajuan')
                ->where('id_pengajuan', $submission)
                ->whereNull('result_notification_read_at')
                ->update(['result_notification_read_at' => now()]);
        }

        return Storage::disk('local')->download($path, $documents->downloadName(
            $path,
            $file,
            $record->nama_lengkap,
            $record->jenis_pengajuan,
            $record->jenis_pengaju
        ), [
            'Content-Type' => $documents->mimeType($path),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function dismissResultNotification(Request $request, int $submission): RedirectResponse
    {
        abort_unless(
            in_array($request->session()->get('actor_role'), ['mahasiswa', 'dosen', 'staff'], true),
            403
        );

        $record = $this->ownedSubmissions($request)
            ->where('id_pengajuan', $submission)
            ->firstOrFail();

        abort_unless(
            $record->status === 'selesai'
                && is_string($record->file_hasil_cek)
                && $record->file_hasil_cek !== ''
                && Storage::disk('local')->exists($record->file_hasil_cek),
            409,
            'Hasil pengecekan belum tersedia.'
        );

        DB::table('form_pengajuan')
            ->where('id_pengajuan', $submission)
            ->whereNull('result_notification_read_at')
            ->update(['result_notification_read_at' => now()]);

        return redirect()->route('dashboard');
    }

    public function markAllResultNotificationsRead(Request $request): RedirectResponse
    {
        abort_unless(
            in_array($request->session()->get('actor_role'), ['mahasiswa', 'dosen', 'staff'], true),
            403
        );

        $submissionIds = $this->ownedSubmissions($request)
            ->where('status', 'selesai')
            ->whereNotNull('file_hasil_cek')
            ->where('file_hasil_cek', '<>', '')
            ->whereNull('result_notification_read_at')
            ->get(['id_pengajuan', 'file_hasil_cek'])
            ->filter(fn ($record): bool => is_string($record->file_hasil_cek)
                && Storage::disk('local')->exists($record->file_hasil_cek))
            ->pluck('id_pengajuan');

        if ($submissionIds->isNotEmpty()) {
            DB::table('form_pengajuan')
                ->whereIn('id_pengajuan', $submissionIds)
                ->whereNull('result_notification_read_at')
                ->update(['result_notification_read_at' => now()]);
        }

        return back();
    }

    private function ownedSubmissions(Request $request): Builder
    {
        $query = DB::table('form_pengajuan');

        if ($request->session()->get('actor_role') === 'staff') {
            return $query->where('id_registrasi', $request->session()->get('actor_id'));
        }

        $identityNumber = $request->session()->get('actor_nim_nip');

        if (is_string($identityNumber) && $identityNumber !== '') {
            return $query->where('nim_nip', $identityNumber);
        }

        return $query->whereRaw('1 = 0');
    }

    public function create(Request $request): RedirectResponse
    {
        abort_unless($request->session()->get('actor_role') !== 'admin', 403);

        return redirect()->route('dashboard');
    }

    public function store(
        Request $request,
        ApplicantProfileService $applicantProfiles,
        SubmissionDocument $documents,
        UploadedFileMalwareScanner $malwareScanner,
        ConfiguredEmailService $emails
    ): RedirectResponse
    {
        abort_unless($request->session()->get('actor_role') !== 'admin', 403);

        if ($this->ownedSubmissions($request)
            ->where(function (Builder $query): void {
                $query->whereIn('status', ['menunggu', 'diproses'])
                    ->orWhere(fn (Builder $query) => $query->where('status', 'selesai')->whereNull('file_hasil_cek'));
            })
            ->exists()) {
            throw ValidationException::withMessages([
                'submission' => 'Pengajuan Anda masih dalam proses. Ajukan pengecekan kembali setelah hasil tersedia.',
            ]);
        }

        $isStudent = $request->session()->get('actor_role') === 'mahasiswa';
        $validated = $request->validate([
            'jenis_pengajuan' => $isStudent
                ? ['required', 'string', 'in:proposal,skripsi']
                : ['exclude'],
            'judul_karya' => ['required', 'string', 'max:255'],
            'file_karya' => ['required', 'bail', 'file', 'max:20480', new SupportedDocument],
            'file_sk' => $isStudent
                ? ['exclude_unless:jenis_pengajuan,skripsi', 'required', 'bail', 'file', 'max:20480', new SupportedDocument]
                : ['exclude'],
        ], [
            'jenis_pengajuan.required' => 'Pilih jenis pengajuan terlebih dahulu.',
            'jenis_pengajuan.in' => 'Jenis pengajuan harus Proposal atau Skripsi.',
            'file_karya.required' => 'File karya ilmiah wajib diunggah.',
            'file_sk.required' => 'File SK wajib diunggah.',
            '*.max' => 'Ukuran file melebihi batas yang diperbolehkan.',
        ]);

        $submissionType = $isStudent ? $validated['jenis_pengajuan'] : null;
        $documentFields = $isStudent && $submissionType === 'skripsi'
            ? ['file_karya', 'file_sk']
            : ['file_karya'];

        foreach ($documentFields as $field) {
            $malwareScanner->scan($request->file($field), $field);
        }

        $profile = $applicantProfiles->forRequest($request);
        if (! $profile || ! $applicantProfiles->isComplete($request)) {
            return redirect()->route('applicant-profile.complete')
                ->withErrors(['profile' => 'Lengkapi profil dan bukti follow terlebih dahulu.']);
        }

        $validated['jenis_pengaju'] = $request->session()->get('actor_role');

        [$namaLengkap, $nimNip] = $this->applicantIdentity($request);
        $storedPaths = [];

        try {
            foreach ($applicantProfiles->proofFields() as $field) {
                $sourcePath = $profile->{$field};
                $extension = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
                $destinationPath = 'pengajuan/'.$field.'/'.Str::uuid().'.'.$extension;

                if (! Storage::disk('local')->copy($sourcePath, $destinationPath)) {
                    throw new RuntimeException('Bukti profil tidak dapat dilampirkan ke pengajuan.');
                }
                $storedPaths[$field] = $destinationPath;
            }

            foreach ($documentFields as $field) {
                if ($request->hasFile($field)) {
                    $storedPaths[$field] = $documents->store($request->file($field), 'pengajuan/'.$field);
                }
            }

            $submittedAt = now();
            $idPengajuan = DB::table('form_pengajuan')->insertGetId([
                'id_registrasi' => $request->session()->get('actor_role') === 'staff'
                    ? $request->session()->get('actor_id')
                    : null,
                'id_admin' => null,
                'nama_lengkap' => $namaLengkap,
                'nim_nip' => $nimNip,
                'jurusan' => $profile->jurusan,
                'email' => $profile->email,
                'jenis_pengaju' => $validated['jenis_pengaju'],
                'no_hp' => $profile->no_hp,
                'tujuan_cek' => 'Lainnya',
                'jenis_pengajuan' => $submissionType,
                'judul_karya' => $validated['judul_karya'],
                'file_karya' => $storedPaths['file_karya'],
                'file_sk' => $storedPaths['file_sk'] ?? null,
                'ss_ig_perpus' => $storedPaths['ss_ig_perpus'],
                'ss_ig_cinta_pustaka' => $storedPaths['ss_ig_cinta_pustaka'],
                'ss_tiktok_cinta_pustaka' => $storedPaths['ss_tiktok_cinta_pustaka'],
                'file_hasil_cek' => null,
                'status' => 'menunggu',
                'alasan_penolakan' => null,
                'tanggal_pengajuan' => $submittedAt,
                'created_at' => $submittedAt,
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete(array_values($storedPaths));

            throw $exception;
        }

        $flash = [
            'submission_id' => $idPengajuan,
            'submission_title' => $validated['judul_karya'],
            'submission_status' => 'Menunggu',
        ];

        try {
            $emails->queue(
                'submission',
                $profile->email,
                [
                    'nama_pengaju' => $namaLengkap,
                    'nomor_pengajuan' => '#SC-'.str_pad((string) $idPengajuan, 3, '0', STR_PAD_LEFT),
                    'jenis_pengajuan' => $submissionType ? ucfirst($submissionType) : 'Karya Ilmiah',
                    'judul_karya' => $validated['judul_karya'],
                ],
                'submission:'.$idPengajuan
            );
        } catch (Throwable $exception) {
            Log::warning('Pengajuan tersimpan, tetapi email penerimaan gagal masuk antrean.', [
                'submission_id' => $idPengajuan,
                'exception' => $emails->redactCredentials($exception->getMessage()),
            ]);
            $flash['submission_email_warning'] = 'Pengajuan tersimpan, tetapi email konfirmasi belum dapat dimasukkan ke antrean.';
        }

        return redirect()->route('dashboard')->with($flash);
    }

    private function applicantIdentity(Request $request): array
    {
        $name = $request->session()->get('actor_name');
        $identityNumber = $request->session()->get('actor_nim_nip');
        $registrationId = $request->session()->get('actor_id');

        if ($request->session()->get('actor_role') === 'staff') {
            $staff = DB::table('registrasi')->where('id_registrasi', $registrationId)->first();
            $name = $staff->nama_lengkap ?? $name;
            $identityNumber = $staff->nip ?? $identityNumber;
        }

        if (! is_string($name) || $name === '' || ! is_string($identityNumber) || $identityNumber === '') {
            throw ValidationException::withMessages([
                'login' => 'Data nama dan NIM/NIP akun belum tersedia. Silakan lengkapi profil terlebih dahulu.',
            ]);
        }

        return [$name, $identityNumber];
    }

    private function submissionTypeLabel(?string $type): string
    {
        return match ($type) {
            'proposal' => 'Proposal',
            'skripsi' => 'Skripsi',
            default => 'Belum ditentukan',
        };
    }
}