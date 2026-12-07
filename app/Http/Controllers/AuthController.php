<?php

namespace App\Http\Controllers;

use App\Services\SiakadInvalidCredentialsException;
use App\Services\SiakadInvalidResponseException;
use App\Services\ApplicantProfileService;
use App\Services\SiakadProfileMappingException;
use App\Services\SiakadService;
use App\Services\SiakadUnavailableException;
use App\Services\UploadedFileMalwareScanner;
use App\Services\ConfiguredEmailService;
use App\Services\SubmissionResultRepairService;
use App\Rules\SupportedDocument;
use App\Support\SubmissionDocument;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use RuntimeException;
use Throwable;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request, SiakadService $siakad, ApplicantProfileService $applicantProfiles): RedirectResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'identifier.required' => 'NIM, NIP, atau username wajib diisi.',
            'identifier.string' => 'Identitas harus berupa teks.',
            'identifier.max' => 'Identitas maksimal 100 karakter.',
            'password.required' => 'Password wajib diisi.',
            'password.string' => 'Password tidak valid.',
            'password.max' => 'Password maksimal 255 karakter.',
        ]);

        $identifier = trim($validated['identifier']);
        $throttleKey = 'silacek-login:'.Str::transliterate(Str::lower($identifier));

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            throw ValidationException::withMessages([
                'login' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($throttleKey).' detik.',
            ]);
        }

        $admin = DB::table('admin')->where('username', $identifier)->first();

        if ($admin && Hash::check($validated['password'], $admin->password)) {
            if (
                ! in_array($admin->role, ['admin', 'superadmin'], true)
                || ! (bool) $admin->is_active
            ) {
                return $this->failedLogin($throttleKey, 'Akun tidak aktif atau tidak memiliki akses login.');
            }

            RateLimiter::clear($throttleKey);
            $this->startActorSession($request, $admin->role, $admin->id_admin, $admin->nama, $admin->password);

            return $admin->role === 'superadmin'
                ? redirect()->intended(route('superadmin.dashboard'))
                : redirect()->intended(route('dashboard'));
        }

        $staff = DB::table('registrasi')
            ->where('nip', $identifier)
            ->orWhere('email', $identifier)
            ->first();

        if ($staff && $staff->status === 'disetujui' && Hash::check($validated['password'], $staff->password)) {
            RateLimiter::clear($throttleKey);
            $this->startActorSession($request, 'staff', $staff->id_registrasi, $staff->nama_lengkap, $staff->password);

            return $this->redirectAfterApplicantLogin($request, $applicantProfiles);
        }

        if ($staff && $staff->status === 'menunggu' && Hash::check($validated['password'], $staff->password)) {
            return $this->failedLogin($throttleKey, 'Akun staff masih menunggu persetujuan admin.');
        }

        try {
            $portalLogin = $siakad->login($identifier, $validated['password']);
        } catch (SiakadInvalidCredentialsException) {
            return $this->failedLogin($throttleKey, 'Username atau password tidak sesuai.');
        } catch (SiakadUnavailableException) {
            return $this->failedLogin($throttleKey, 'Layanan SiAkad tidak dapat dihubungi atau sedang mengalami gangguan. Silakan coba lagi.');
        } catch (SiakadInvalidResponseException) {
            return $this->failedLogin($throttleKey, 'Respons SiAkad tidak sesuai format. Silakan hubungi administrator.');
        }

        $token = $portalLogin['token'];
        if (data_get($portalLogin['response'], 'data.role') === 'dosen') {
            $identity = data_get($portalLogin['response'], 'data.username');
            if (! is_string($identity) || trim($identity) === '') {
                $this->logoutPortalToken($siakad, $token);

                return $this->failedLogin($throttleKey, 'Respons login SiAkad tidak memuat NIP yang valid.');
            }

            $portalActor = [
                'name' => 'Dosen',
                'identity' => trim($identity),
                'department' => ApplicantProfileService::DOSEN_INSTITUTION,
                'role' => 'dosen',
            ];
        } else {
            try {
                $profile = $siakad->profil($token);
                $portalActor = $this->portalActorFromProfile($profile);
            } catch (SiakadUnavailableException) {
                $this->logoutPortalToken($siakad, $token);

                return $this->failedLogin($throttleKey, 'Layanan SiAkad tidak dapat dihubungi atau sedang mengalami gangguan. Silakan coba lagi.');
            } catch (SiakadProfileMappingException) {
                $this->logoutPortalToken($siakad, $token);

                return $this->failedLogin($throttleKey, 'Login SiAkad berhasil, tetapi pemetaan data profil belum dikonfigurasi. Hubungi administrator.');
            } catch (SiakadInvalidResponseException) {
                $this->logoutPortalToken($siakad, $token);

                return $this->failedLogin($throttleKey, 'Respons profil SiAkad tidak sesuai format. Silakan hubungi administrator.');
            }
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $request->session()->put([
            'actor_role' => $portalActor['role'],
            'actor_name' => $portalActor['name'],
            'actor_nim_nip' => $portalActor['identity'],
            'actor_jurusan' => $portalActor['department'],
            'portal_token' => $token,
        ]);
        Cookie::queue(Cookie::forget('silacek_remember'));

        return $this->redirectAfterApplicantLogin($request, $applicantProfiles);
    }

    private function redirectAfterApplicantLogin(Request $request, ApplicantProfileService $applicantProfiles): RedirectResponse
    {
        if ($request->session()->get('actor_role') === 'dosen') {
            $profile = $applicantProfiles->forRequest($request);
            if (is_string($profile->nama_lengkap ?? null) && trim($profile->nama_lengkap) !== '') {
                $request->session()->put('actor_name', $profile->nama_lengkap);
            }
        }

        if (! $applicantProfiles->isComplete($request)) {
            return redirect()->route('applicant-profile.complete');
        }

        return redirect()->route('dashboard');
    }

    private function portalActorFromProfile(array $profile): array
    {
        $fields = config('services.siakad.profile_fields', []);
        $roles = config('services.siakad.profile_roles', []);

        foreach (['name', 'identity', 'department'] as $field) {
            if (! is_string($fields[$field] ?? null) || $fields[$field] === '') {
                throw new SiakadProfileMappingException('Pemetaan field profil Portal belum dikonfigurasi.');
            }
        }

        $name = data_get($profile, $fields['name'] ?? '');
        $identity = data_get($profile, $fields['identity'] ?? '');
        $department = data_get($profile, $fields['department'] ?? '');

        if (! is_string($name) || trim($name) === ''
            || (! is_string($identity) && ! is_int($identity))
            || trim((string) $identity) === ''
            || ! is_string($department) || trim($department) === '') {
            throw new SiakadInvalidResponseException('Profil Portal tidak memuat data pengguna yang diperlukan.');
        }

        $role = $this->portalRoleFromProfile($profile, $fields, $roles);

        return [
            'name' => trim($name),
            'identity' => trim((string) $identity),
            'department' => trim($department),
            'role' => $role,
        ];
    }

    private function portalRoleFromProfile(array $profile, array $fields, array $roles): string
    {
        $roleField = $fields['role'] ?? null;
        $studentValue = $roles['mahasiswa'] ?? null;
        $lecturerValue = $roles['dosen'] ?? null;

        if (is_string($roleField) && $roleField !== ''
            && is_string($studentValue) && $studentValue !== ''
            && is_string($lecturerValue) && $lecturerValue !== ''
            && $studentValue !== $lecturerValue) {
            $roleValue = data_get($profile, $roleField);
            $roleValue = is_string($roleValue) || is_int($roleValue) ? (string) $roleValue : null;

            return match ($roleValue) {
                $studentValue => 'mahasiswa',
                $lecturerValue => 'dosen',
                default => throw new SiakadInvalidResponseException('Jenis pengguna pada profil Portal tidak dikenali.'),
            };
        }

        $markers = config('services.siakad.profile_role_markers', []);
        $studentMarker = $markers['mahasiswa'] ?? null;
        $lecturerMarker = $markers['dosen'] ?? null;
        $hasStudentMarker = is_string($studentMarker) && $studentMarker !== ''
            && $this->hasProfileValue(data_get($profile, $studentMarker));
        $hasLecturerMarker = is_string($lecturerMarker) && $lecturerMarker !== ''
            && $this->hasProfileValue(data_get($profile, $lecturerMarker));

        if ($hasStudentMarker === $hasLecturerMarker) {
            throw new SiakadProfileMappingException('Pemetaan jenis pengguna Portal belum dikonfigurasi atau ambigu.');
        }

        return $hasStudentMarker ? 'mahasiswa' : 'dosen';
    }

    private function hasProfileValue(mixed $value): bool
    {
        return (is_string($value) && trim($value) !== '')
            || (is_int($value) && $value > 0);
    }

    private function failedLogin(string $throttleKey, string $message): RedirectResponse
    {
        RateLimiter::hit($throttleKey, 60);

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $message = 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($throttleKey).' detik.';
        }

        throw ValidationException::withMessages(['login' => $message]);
    }

    private function logoutPortalToken(SiakadService $siakad, string $token): void
    {
        try {
            $siakad->logout($token);
        } catch (Throwable) {
            // Token tidak disimpan jika profil tidak berhasil dibaca.
        }
    }

    public function showRegistration(): View
    {
        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:100', 'regex:/^[\p{L}\p{M} .,\x27\x{2019}\x{2010}\x{2011}-]+$/u'],
            'nip' => ['required', 'digits:18', 'unique:registrasi,nip'],
            'email' => ['required', 'email', 'max:100', 'unique:registrasi,email'],
            'no_hp' => ['required', 'regex:/^628[0-9]{8,12}$/'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'nama_lengkap.regex' => 'Nama hanya boleh berisi huruf, spasi, titik, koma, apostrof, dan tanda strip.',
            'nip.digits'         => 'NIP harus berupa 18 digit angka.',
            'nip.unique'         => 'NIP sudah terdaftar.',
            'no_hp.regex'        => 'Nomor HP tidak valid (contoh: 62XXXXXXXXXXX).',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
        ]);

        DB::table('registrasi')->insert([
            'nama_lengkap' => $validated['nama_lengkap'],
            'nip' => $validated['nip'],
            'email' => $validated['email'],
            'no_hp' => $validated['no_hp'],
            'password' => Hash::make($validated['password']),
            'status' => 'menunggu',
            'created_at' => now(),
        ]);

        return redirect()->route('login')->with('status', 'Pendaftaran berhasil dikirim. Silakan tunggu persetujuan.');
    }

    public function dashboard(Request $request, SubmissionResultRepairService $resultRepairs): View|Response
    {
        if (session('actor_role') === 'admin') {
            return $this->adminDashboard($request);
        }

        if (session('actor_role') === 'superadmin') {
            return redirect()->route('superadmin.dashboard');
        }

        $query = DB::table('form_pengajuan');
        if ($request->session()->get('actor_role') === 'staff') {
            $query->where('id_registrasi', $request->session()->get('actor_id'));
        } else {
            $identityNumber = $request->session()->get('actor_nim_nip');
            if (is_string($identityNumber) && $identityNumber !== '') {
                $query->where('nim_nip', $identityNumber);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $recentSubmissions = (clone $query)
            ->orderByDesc('id_pengajuan')
            ->get();
        $latestSubmission = (clone $query)->orderByDesc('id_pengajuan')->first();
        $activeSubmission = (clone $query)->where(function ($query): void {
            $query->whereIn('status', ['menunggu', 'diproses'])
                ->orWhere(fn ($query) => $query->where('status', 'selesai')->whereNull('file_hasil_cek'));
        })
            ->orderByDesc('tanggal_pengajuan')
            ->first();
        $rowNumber = 1;
        foreach ($recentSubmissions as $submission) {
            $submission->row_number = $rowNumber++;
            $submission->result_available = $submission->status === 'selesai'
                && is_string($submission->file_hasil_cek)
                && $submission->file_hasil_cek !== ''
                && Storage::disk('local')->exists($submission->file_hasil_cek);
            $submission->jenis_pengajuan_label = $this->submissionTypeLabel($submission->jenis_pengajuan);
            $submission->status_label = match ($submission->status) {
                'diproses' => 'Dokumen Sedang Diverifikasi',
                'selesai' => $submission->file_hasil_cek ? 'Hasil Tersedia' : 'Menunggu Hasil',
                'ditolak' => 'Ditolak',
                default => 'Menunggu',
            };
            $submission->progress_step = match (true) {
                $submission->status === 'selesai' && is_string($submission->file_hasil_cek) && $submission->file_hasil_cek !== '' => 3,
                $submission->status === 'diproses' => 2,
                default => 1,
            };
        }
        $resultRepairs->attachToSubmissions($recentSubmissions);
        if ($latestSubmission !== null) {
            $latestSubmission->jenis_pengajuan_label = $this->submissionTypeLabel($latestSubmission->jenis_pengajuan);
            $latestSubmission->progress_step = match (true) {
                $latestSubmission->status === 'selesai' && is_string($latestSubmission->file_hasil_cek) && $latestSubmission->file_hasil_cek !== '' => 3,
                $latestSubmission->status === 'diproses' => 2,
                default => 1,
            };
        }

        return view('auth.dashboard', [
            'latestSubmission' => $latestSubmission,
            'recentSubmissions' => $recentSubmissions,
            'activeSubmission' => $activeSubmission,
            'dashboardProgress' => $latestSubmission?->progress_step ?? 0,
        ]);
    }

    public function adminDashboard(Request $request): Response
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        $statusCounts = DB::table('form_pengajuan')
            ->selectRaw('status, COUNT(*) as amount')
            ->groupBy('status')
            ->pluck('amount', 'status');
        $latestSubmissions = DB::table('form_pengajuan')
            ->orderByDesc('id_pengajuan')
            ->paginate(10)
            ->withQueryString();
        $rowNumber = ($latestSubmissions->currentPage() - 1) * $latestSubmissions->perPage() + 1;
        foreach ($latestSubmissions as $submission) {
            $submission->row_number = $rowNumber++;
        }
        $totalSubmissions = (int) $statusCounts->sum();
        $roleTotals = DB::table('form_pengajuan')
            ->selectRaw('jenis_pengaju, COUNT(*) as amount')
            ->groupBy('jenis_pengaju')
            ->pluck('amount', 'jenis_pengaju');
        $roleCounts = [
            'mahasiswa' => (int) ($roleTotals['mahasiswa'] ?? 0),
            'staff' => (int) ($roleTotals['staff'] ?? 0),
            'dosen' => (int) ($roleTotals['dosen'] ?? 0),
        ];
        $maxRoleTotal = max(1, ...array_values($roleCounts));
        $roleRows = collect($roleCounts)->map(fn (int $total, string $role): array => [
            'label' => ucfirst($role),
            'total' => $total,
            'percentage' => $totalSubmissions > 0 ? (int) round(($total / $totalSubmissions) * 100) : 0,
            'bar_percentage' => (int) round(($total / $maxRoleTotal) * 100),
        ])->values();
        $trendEnd = Carbon::today();
        $trendStart = $trendEnd->copy()->subDays(6);
        $dailyCounts = DB::table('form_pengajuan')
            ->selectRaw('DATE(tanggal_pengajuan) as day, COUNT(*) as amount')
            ->whereDate('tanggal_pengajuan', '>=', $trendStart->toDateString())
            ->whereDate('tanggal_pengajuan', '<=', $trendEnd->toDateString())
            ->groupByRaw('DATE(tanggal_pengajuan)')
            ->pluck('amount', 'day');
        $trendRows = collect(CarbonPeriod::create($trendStart, $trendEnd))->map(function ($day) use ($dailyCounts): array {
            $key = $day->toDateString();

            return [
                'label' => $day->locale('id')->translatedFormat('d M'),
                'total' => (int) ($dailyCounts[$key] ?? 0),
                'is_today' => $day->isToday(),
            ];
        })->values();
        $maxDailyTotal = max(1, (int) $trendRows->max('total'));
        $unreadRepairRequests = collect();
        $unreadRepairRequestCount = 0;
        if (Schema::hasTable('submission_result_repair_requests')
            && Schema::hasColumn('submission_result_repair_requests', 'admin_read_at')) {
            $repairNotifications = DB::table('submission_result_repair_requests')
                ->whereNull('admin_read_at');
            $unreadRepairRequestCount = (clone $repairNotifications)->count();
            $unreadRepairRequests = $repairNotifications
                ->join('form_pengajuan', 'form_pengajuan.id_pengajuan', '=', 'submission_result_repair_requests.submission_id')
                ->orderByDesc('submission_result_repair_requests.requested_at')
                ->limit(8)
                ->get([
                    'submission_result_repair_requests.id',
                    'submission_result_repair_requests.submission_id',
                    'submission_result_repair_requests.reason',
                    'submission_result_repair_requests.requested_at',
                    'form_pengajuan.nama_lengkap',
                    'form_pengajuan.judul_karya',
                    'form_pengajuan.jenis_pengaju',
                ]);
        }

        return response()->view('admin.dashboard', [
            'adminName' => $request->session()->get('actor_name', 'Admin'),
            'totalSubmissions' => $totalSubmissions,
            'pendingSubmissions' => (int) ($statusCounts['menunggu'] ?? 0),
            'processingSubmissions' => (int) ($statusCounts['diproses'] ?? 0),
            'completedSubmissions' => (int) ($statusCounts['selesai'] ?? 0),
            'latestSubmissions' => $latestSubmissions,
            'allSubmissionsCount' => $totalSubmissions,
            'roleRows' => $roleRows,
            'trendRows' => $trendRows,
            'maxDailyTotal' => $maxDailyTotal,
            'unreadRepairRequests' => $unreadRepairRequests,
            'unreadRepairRequestCount' => $unreadRepairRequestCount,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function adminSubmissions(Request $request): View
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(['mahasiswa', 'dosen', 'staff'])],
            'status' => ['nullable', Rule::in(['menunggu', 'diproses', 'selesai', 'ditolak'])],
        ]);
        $search = trim($filters['search'] ?? '');
        $role = $filters['role'] ?? '';
        $status = $filters['status'] ?? '';

        $query = DB::table('form_pengajuan');
        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('nama_lengkap', 'like', '%'.$search.'%')
                    ->orWhere('nim_nip', 'like', '%'.$search.'%')
                    ->orWhere('judul_karya', 'like', '%'.$search.'%')
                    ->orWhere('tujuan_cek', 'like', '%'.$search.'%')
                    ->orWhere('jenis_pengajuan', 'like', '%'.$search.'%');

                if (preg_match('/^(?:#?SC-?)?0*(\d+)$/i', $search, $matches) === 1) {
                    $builder->orWhere('id_pengajuan', (int) $matches[1]);
                }
            });
        }
        if ($role !== '') {
            $query->where('jenis_pengaju', $role);
        }
        if ($status !== '') {
            $query->where('status', $status);
        }

        $submissions = $query
            ->orderByDesc('id_pengajuan')
            ->paginate(10)
            ->withQueryString();
        $rowNumber = ($submissions->currentPage() - 1) * $submissions->perPage() + 1;
        foreach ($submissions as $submission) {
            $submission->row_number = $rowNumber++;
        }
        $allSubmissions = DB::table('form_pengajuan');
        $dateBounds = (clone $allSubmissions)
            ->selectRaw('MIN(tanggal_pengajuan) as earliest, MAX(tanggal_pengajuan) as latest')
            ->first();

        return view('admin.submissions', [
            'adminName' => $request->session()->get('actor_name', 'Admin'),
            'submissions' => $submissions,
            'search' => $search,
            'role' => $role,
            'status' => $status,
            'totalSubmissions' => (clone $allSubmissions)->count(),
            'pendingSubmissions' => (clone $allSubmissions)->where('status', 'menunggu')->count(),
            'processingSubmissions' => (clone $allSubmissions)->where('status', 'diproses')->count(),
            'completedSubmissions' => (clone $allSubmissions)->where('status', 'selesai')->count(),
            'dateRangeStart' => $dateBounds->earliest ? Carbon::parse($dateBounds->earliest) : null,
            'dateRangeEnd' => $dateBounds->latest ? Carbon::parse($dateBounds->latest) : null,
        ]);
    }

    public function adminResultArchive(Request $request): View
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($filters['search'] ?? '');
        $query = DB::table('form_pengajuan')
            ->where('status', 'selesai')
            ->whereNotNull('file_hasil_cek')
            ->where('file_hasil_cek', '<>', '');

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('nama_lengkap', 'like', '%'.$search.'%')
                    ->orWhere('judul_karya', 'like', '%'.$search.'%')
                    ->orWhere('jenis_pengajuan', 'like', '%'.$search.'%');

                if (preg_match('/^(?:#?SC-?)?0*(\d+)$/i', $search, $matches) === 1) {
                    $builder->orWhere('id_pengajuan', (int) $matches[1]);
                }
            });
        }

        $availableIds = $query->get(['id_pengajuan', 'file_hasil_cek'])
            ->filter(fn ($submission): bool => Storage::disk('local')->exists($submission->file_hasil_cek))
            ->pluck('id_pengajuan');
        $submissions = DB::table('form_pengajuan')
            ->whereIn('id_pengajuan', $availableIds)
            ->orderByDesc('id_pengajuan')
            ->paginate(10)
            ->withQueryString();

        $rowNumber = ($submissions->currentPage() - 1) * $submissions->perPage() + 1;
        $submissions->getCollection()->transform(function ($submission) use (&$rowNumber) {
            $submission->row_number = $rowNumber++;
            $submission->jenis_pengajuan_label = $this->submissionTypeLabel($submission->jenis_pengajuan);
            $submission->result_mime_type = Storage::disk('local')->mimeType($submission->file_hasil_cek)
                ?: 'application/octet-stream';
            $submission->archive_files = collect([
                ['field' => 'file_karya', 'label' => 'File Karya Ilmiah'],
                [
                    'field' => 'file_sk',
                    'label' => $submission->jenis_pengaju === 'mahasiswa' ? 'SK' : 'File Pendukung Penelitian',
                ],
                ['field' => 'ss_ig_perpus', 'label' => 'Bukti Instagram Perpustakaan'],
                ['field' => 'ss_ig_cinta_pustaka', 'label' => 'Bukti Instagram Cinta Pustaka'],
                ['field' => 'ss_tiktok_cinta_pustaka', 'label' => 'Bukti TikTok Cinta Pustaka'],
            ])->map(function (array $file) use ($submission): ?array {
                $path = $submission->{$file['field']};

                if (! is_string($path) || $path === '' || ! Storage::disk('local')->exists($path)) {
                    return null;
                }

                return [
                    ...$file,
                    'name' => basename($path),
                    'mime_type' => Storage::disk('local')->mimeType($path) ?: 'application/octet-stream',
                    'size' => Storage::disk('local')->size($path),
                ];
            })->filter()->values();

            return $submission;
        });

        return view('admin.results', [
            'adminName' => $request->session()->get('actor_name', 'Admin'),
            'pendingSubmissions' => DB::table('form_pengajuan')->where('status', 'menunggu')->count(),
            'search' => $search,
            'submissions' => $submissions,
        ]);
    }

    public function adminUsers(Request $request): View
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        $activeTab = $request->query('tab') === 'staff' ? 'staff' : 'approval';
        $staffAccountsQuery = DB::table('registrasi')->where('status', 'disetujui');

        if (Schema::hasColumn('registrasi', 'created_at')) {
            $staffAccountsQuery->orderByDesc('created_at');
        }

        $staffAccountsQuery->orderByDesc('id_registrasi');

        return view('admin.users', [
            'adminName' => $request->session()->get('actor_name', 'Admin'),
            'pendingSubmissions' => DB::table('form_pengajuan')->where('status', 'menunggu')->count(),
            'activeTab' => $activeTab,
            'registrations' => $activeTab === 'approval'
                ? DB::table('registrasi')
                    ->where('status', 'menunggu')
                    ->orderByDesc('id_registrasi')
                    ->paginate(10, ['*'], 'pending_page')
                    ->withQueryString()
                : null,
            'staffAccounts' => $activeTab === 'staff'
                ? (clone $staffAccountsQuery)->paginate(10, ['*'], 'staff_page')->withQueryString()
                : null,
        ]);
    }

    public function approveAdminUser(Request $request, ConfiguredEmailService $emails, int $registration): RedirectResponse
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        $updated = DB::table('registrasi')
            ->where('id_registrasi', $registration)
            ->where('status', 'menunggu')
            ->update(['status' => 'disetujui']);

        if ($updated === 0) {
            $account = DB::table('registrasi')
                ->where('id_registrasi', $registration)
                ->first(['id_registrasi', 'status']);
            abort_if($account === null, 404);

            if ($account->status === 'disetujui') {
                return redirect()->route('admin.users.index')->with('status', 'Akun staff tersebut sudah disetujui sebelumnya.');
            }

            return redirect()->route('admin.users.index')->with('approval_error', 'Akun staff tidak lagi menunggu persetujuan.');
        }

        $staff = DB::table('registrasi')
            ->where('id_registrasi', $registration)
            ->first(['nama_lengkap', 'email', 'nip']);
        abort_if($staff === null, 404);

        $notificationError = $this->sendStaffApprovalNotification($emails, $staff, $registration);
        if ($notificationError !== null) {
            return redirect()->route('admin.users.index')
                ->with('approval_warning', $notificationError);
        }

        return redirect()->route('admin.users.index')
            ->with('status', 'Akun staff '.$staff->nama_lengkap.' berhasil disetujui dan email notifikasi dimasukkan ke antrean.');
    }

    public function resendAdminUserApprovalNotification(Request $request, ConfiguredEmailService $emails, int $registration): RedirectResponse
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        $staff = DB::table('registrasi')
            ->where('id_registrasi', $registration)
            ->where('status', 'disetujui')
            ->first(['nama_lengkap', 'email', 'nip']);
        abort_if($staff === null, 404);

        $notificationError = $this->sendStaffApprovalNotification($emails, $staff, $registration, true);
        if ($notificationError !== null) {
            return redirect()->route('admin.users.index', ['tab' => 'staff'])
                ->with('approval_warning', $notificationError);
        }

        return redirect()->route('admin.users.index', ['tab' => 'staff'])
            ->with('status', 'Email pemberitahuan login dimasukkan ke antrean untuk '.$staff->email.'.');
    }

    public function rejectAdminUser(Request $request, ConfiguredEmailService $emails, int $registration): RedirectResponse
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);
        $validated = $request->validate([
            'alasan_penolakan' => ['required', 'string', 'max:2000'],
        ]);
        if (trim($validated['alasan_penolakan']) === '') {
            throw ValidationException::withMessages([
                'alasan_penolakan' => 'Alasan penolakan wajib diisi.',
            ]);
        }

        $staff = DB::transaction(function () use ($request, $registration, $validated): object {
            $staff = DB::table('registrasi')
                ->where('id_registrasi', $registration)
                ->first(['id_registrasi', 'nama_lengkap', 'email', 'nip', 'status']);
            abort_if($staff === null, 404);
            abort_if($staff->status !== 'menunggu', 409, 'Pendaftaran staff sudah diproses.');

            $updated = DB::table('registrasi')
                ->where('id_registrasi', $registration)
                ->where('status', 'menunggu')
                ->update(['status' => 'ditolak']);
            abort_if($updated !== 1, 409, 'Pendaftaran staff sudah diproses.');

            DB::table('staff_registration_rejections')->insert([
                'registration_id' => $registration,
                'admin_id' => $request->session()->get('actor_id'),
                'reason' => trim($validated['alasan_penolakan']),
                'rejected_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $staff;
        });

        try {
            $emails->queue(
                'staff_rejection',
                $staff->email,
                ['nama_penerima' => $staff->nama_lengkap, 'alasan_penolakan' => trim($validated['alasan_penolakan'])],
                'staff-rejection:'.$registration
            );
        } catch (Throwable $exception) {
            Log::warning('Keputusan penolakan staf tersimpan, tetapi email belum dapat dimasukkan ke antrean.', [
                'registration_id' => $registration,
                'exception' => $emails->redactCredentials($exception->getMessage()),
            ]);

            return redirect()->route('admin.users.index')
                ->with('approval_warning', 'Pendaftaran ditolak dan alasan tersimpan, tetapi email gagal dimasukkan ke antrean.');
        }

        return redirect()->route('admin.users.index')
            ->with('status', 'Pendaftaran '.$staff->nama_lengkap.' ditolak; email pemberitahuan dimasukkan ke antrean.');
    }

    private function sendStaffApprovalNotification(
        ConfiguredEmailService $emails,
        object $staff,
        int $registration,
        bool $isRetry = false
    ): ?string
    {
        try {
            $suffix = $isRetry ? ':resend:'.now()->toDateString() : ':approved';
            $status = $emails->queue(
                'staff_approval',
                $staff->email,
                [
                    'nama_penerima' => $staff->nama_lengkap,
                    'nip' => $staff->nip,
                    'tautan_login' => route('login'),
                ],
                'staff-approval:'.$registration.$suffix
            );

            return $status === 'sent' ? 'Email notifikasi akun sudah pernah dikirim.' : null;
        } catch (Throwable $exception) {
            Log::warning('Gagal memasukkan notifikasi persetujuan staf ke antrean.', [
                'registration_id' => $registration,
                'exception' => $emails->redactCredentials($exception->getMessage()),
            ]);

            return 'Akun berhasil diproses, tetapi email notifikasi gagal dimasukkan ke antrean. Periksa konfigurasi dan log aplikasi.';
        }
    }

    public function adminReports(Request $request): View
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        return view('admin.reports', [
            'adminName' => $request->session()->get('actor_name', 'Admin'),
            'pendingSubmissions' => DB::table('form_pengajuan')->where('status', 'menunggu')->count(),
            'reports' => DB::table('admin_report_downloads')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(10),
        ]);
    }

    public function downloadAdminReport(Request $request)
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        $validated = $request->validate([
            'report_type' => ['nullable', 'required_without:report_history_id', Rule::in(['weekly', 'monthly', 'summary'])],
            'month' => ['nullable', 'required_if:report_type,monthly', 'date_format:Y-m'],
            'report_history_id' => ['nullable', 'integer', 'exists:admin_report_downloads,id'],
        ]);

        $history = isset($validated['report_history_id'])
            ? DB::table('admin_report_downloads')->where('id', $validated['report_history_id'])->first()
            : null;
        abort_if(isset($validated['report_history_id']) && $history === null, 404);

        if ($history) {
            $reportType = $history->report_type;
            $startDate = $history->period_start ? Carbon::parse($history->period_start) : null;
            $endDate = $history->period_end ? Carbon::parse($history->period_end) : null;
        } else {
            $reportType = $validated['report_type'];
            $today = Carbon::today();
            $startDate = match ($reportType) {
                'weekly' => $today->copy()->subDays(6),
                'monthly' => Carbon::createFromFormat('!Y-m', $validated['month'])->startOfMonth(),
                default => null,
            };
            $endDate = match ($reportType) {
                'weekly' => $today,
                'monthly' => $startDate?->copy()->endOfMonth(),
                default => null,
            };
        }

        $reportName = match ($reportType) {
            'weekly' => 'Mingguan',
            'monthly' => 'Bulanan',
            default => 'Ringkasan',
        };
        $periodLabel = match ($reportType) {
            'weekly' => $startDate->locale('id')->translatedFormat('d F Y').' - '.$endDate->locale('id')->translatedFormat('d F Y'),
            'monthly' => $startDate->locale('id')->translatedFormat('F Y'),
            default => 'Seluruh Data',
        };
        $summaryQuery = $this->applyDashboardDateRange(DB::table('form_pengajuan'), $startDate, $endDate);
        $total = (clone $summaryQuery)->count();
        $statusCounts = (clone $summaryQuery)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');
        $filenamePeriod = match ($reportType) {
            'weekly' => Carbon::today()->format('Y-m-d'),
            'monthly' => $startDate->format('Y-m'),
            default => Carbon::today()->format('Y-m-d'),
        };
        $filename = 'Laporan_'.$reportName.'_'.$filenamePeriod.'.xlsx';
        $worksheetPath = tempnam(sys_get_temp_dir(), 'silacek-worksheet-');
        $workbookPath = tempnam(sys_get_temp_dir(), 'silacek-report-');

        if ($worksheetPath === false || $workbookPath === false) {
            if (is_string($worksheetPath)) {
                $this->removeTemporaryReportFile($worksheetPath);
            }
            if (is_string($workbookPath)) {
                $this->removeTemporaryReportFile($workbookPath);
            }

            throw new RuntimeException('Tidak dapat menyiapkan berkas sementara untuk laporan.');
        }

        $worksheet = fopen($worksheetPath, 'wb');
        if ($worksheet === false) {
            $this->removeTemporaryReportFile($worksheetPath);
            $this->removeTemporaryReportFile($workbookPath);

            throw new RuntimeException('Tidak dapat menulis lembar kerja laporan.');
        }

        $rowNumber = 0;
        $writeRow = function (array $values) use ($worksheet, &$rowNumber): void {
            $rowNumber++;
            $xml = '<row r="'.$rowNumber.'">';

            foreach ($values as $index => $value) {
                $columnNumber = $index + 1;
                $column = '';
                while ($columnNumber > 0) {
                    $remainder = ($columnNumber - 1) % 26;
                    $column = chr(65 + $remainder).$column;
                    $columnNumber = intdiv($columnNumber - 1, 26);
                }

                $cellReference = $column.$rowNumber;
                if (is_int($value)) {
                    $xml .= '<c r="'.$cellReference.'"><v>'.$value.'</v></c>';
                } else {
                    $text = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $xml .= '<c r="'.$cellReference.'" t="inlineStr"><is><t xml:space="preserve">'.$text.'</t></is></c>';
                }
            }

            if (fwrite($worksheet, $xml.'</row>') === false) {
                throw new RuntimeException('Gagal menulis baris laporan.');
            }
        };
        $workbookReady = false;

        try {
            if (fwrite($worksheet, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>') === false) {
                throw new RuntimeException('Gagal menyiapkan lembar kerja laporan.');
            }

            $writeRow(['Laporan SILACEK - '.$reportName]);
            $writeRow(['Periode', $periodLabel]);
            $writeRow(['Total Pengajuan', $total]);
            $writeRow(['Menunggu', (int) ($statusCounts['menunggu'] ?? 0)]);
            $writeRow(['Dokumen Sedang Diverifikasi', (int) ($statusCounts['diproses'] ?? 0)]);
            $writeRow(['Selesai', (int) ($statusCounts['selesai'] ?? 0)]);
            $writeRow(['Ditolak', (int) ($statusCounts['ditolak'] ?? 0)]);
            $writeRow([]);
            $writeRow(['No.', 'Nama Pengaju', 'NIM/NIP', 'Jenis Pengguna', 'Judul Karya Ilmiah', 'Tanggal Pengajuan', 'Status', 'Tanggal Notifikasi Hasil']);

            $submissionNumber = 0;
            $rowsQuery = $this->applyDashboardDateRange(DB::table('form_pengajuan'), $startDate, $endDate)
                ->orderByDesc('id_pengajuan');
            $rowsQuery->chunk(500, function ($rows) use ($writeRow, &$submissionNumber): void {
                foreach ($rows as $row) {
                    $submissionNumber++;
                    $writeRow([
                        $submissionNumber,
                        $row->nama_lengkap,
                        $row->nim_nip,
                        match ($row->jenis_pengaju) {
                            'mahasiswa' => 'Mahasiswa',
                            'dosen' => 'Dosen',
                            'staff' => 'Staf',
                            default => ucfirst($row->jenis_pengaju),
                        },
                        $row->judul_karya,
                        $row->tanggal_pengajuan,
                        match ($row->status) {
                            'menunggu' => 'Menunggu',
                            'diproses' => 'Dokumen Sedang Diverifikasi',
                            'selesai' => 'Selesai',
                            'ditolak' => 'Ditolak',
                            default => ucfirst($row->status),
                        },
                        $row->hasil_email_sent_at,
                    ]);
                }
            });

            if (fwrite($worksheet, '</sheetData></worksheet>') === false || ! fclose($worksheet)) {
                throw new RuntimeException('Gagal menyelesaikan lembar kerja laporan.');
            }

            $zip = new \ZipArchive();
            if ($zip->open($workbookPath, \ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Tidak dapat membuat berkas Excel laporan.');
            }

            $zipFiles = [
                '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
                '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Laporan" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            ];

            foreach ($zipFiles as $path => $contents) {
                if (! $zip->addFromString($path, $contents)) {
                    throw new RuntimeException('Gagal menyusun berkas Excel laporan.');
                }
            }
            if (! $zip->addFile($worksheetPath, 'xl/worksheets/sheet1.xml') || ! $zip->close()) {
                throw new RuntimeException('Gagal menyelesaikan berkas Excel laporan.');
            }

            DB::table('admin_report_downloads')->insert([
                'report_type' => $reportType,
                'period_start' => $startDate?->toDateString(),
                'period_end' => $endDate?->toDateString(),
                'created_by' => $request->session()->get('actor_name', 'Admin'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $workbookReady = true;
        } finally {
            if (is_resource($worksheet)) {
                fclose($worksheet);
            }
            $this->removeTemporaryReportFile($worksheetPath);
            if (! $workbookReady) {
                $this->removeTemporaryReportFile($workbookPath);
            }
        }

        return response()
            ->download($workbookPath, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    private function removeTemporaryReportFile(string $path): void
    {
        if (is_file($path) && ! unlink($path)) {
            Log::warning('Tidak dapat menghapus berkas sementara laporan.', ['path' => $path]);
        }
    }

    public function adminSubmissionDetail(
        Request $request,
        SubmissionDocument $documents,
        SubmissionResultRepairService $resultRepairs,
        int $submission
    ): View
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        DB::table('form_pengajuan')
            ->where('id_pengajuan', $submission)
            ->where('status', 'menunggu')
            ->update(['status' => 'diproses']);

        $record = DB::table('form_pengajuan')
            ->where('id_pengajuan', $submission)
            ->first();

        abort_if($record === null, 404);

        $resultRepairRequests = collect();
        if (Schema::hasTable('submission_result_repair_requests')) {
            if (Schema::hasColumn('submission_result_repair_requests', 'admin_read_at')) {
                DB::table('submission_result_repair_requests')
                    ->where('submission_id', $submission)
                    ->whereNull('admin_read_at')
                    ->update(['admin_read_at' => now()]);
            }
            $resultRepairs->attachToSubmissions([$record]);
            $resultRepairRequests = $record->result_repair_requests;
        }

        $record->jenis_pengajuan_label = $this->submissionTypeLabel($record->jenis_pengajuan);
        $documentPath = $record->file_karya;
        $documentExists = is_string($documentPath) && Storage::disk('local')->exists($documentPath);
        $documentSize = $documentExists ? Storage::disk('local')->size($documentPath) : null;
        $documentMimeType = $documentExists ? Storage::disk('local')->mimeType($documentPath) : null;
        $workDocumentDefinitions = [
            ['field' => 'file_karya', 'label' => 'File Karya Ilmiah'],
        ];
        if ($record->jenis_pengaju === 'mahasiswa' && $record->jenis_pengajuan === 'skripsi') {
            $workDocumentDefinitions[] = [
                'field' => 'file_sk',
                'label' => 'SK',
            ];
        }
        $workDocuments = collect($workDocumentDefinitions)->map(function (array $document) use ($record, $documents): array {
            $path = $record->{$document['field']};
            $exists = is_string($path) && Storage::disk('local')->exists($path);
            $downloadName = $exists ? $documents->downloadName(
                $path,
                $document['field'],
                $record->nama_lengkap,
                $record->jenis_pengajuan,
                $record->jenis_pengaju
            ) : '';

            return [
                ...$document,
                'name' => $downloadName,
                'extension' => $exists ? strtoupper(pathinfo($downloadName, PATHINFO_EXTENSION)) : '',
                'exists' => $exists,
                'size' => $exists ? Storage::disk('local')->size($path) : null,
                'mime_type' => $exists ? $documents->mimeType($path) : null,
            ];
        });
        $resultExists = is_string($record->file_hasil_cek) && Storage::disk('local')->exists($record->file_hasil_cek);
        $resultDownloadName = $resultExists
            ? $documents->downloadName(
                $record->file_hasil_cek,
                'file_hasil_cek',
                $record->nama_lengkap,
                $record->jenis_pengajuan,
                $record->jenis_pengaju
            )
            : '';
        $proofLabels = [
            'ss_ig_perpus' => 'Instagram Perpustakaan',
            'ss_ig_cinta_pustaka' => 'Instagram Cinta Pustaka',
            'ss_tiktok_cinta_pustaka' => 'TikTok Cinta Pustaka',
        ];
        $socialProofs = [];
        foreach ($proofLabels as $field => $label) {
            $path = $record->{$field};
            if (! is_string($path) || $path === '' || ! Storage::disk('local')->exists($path)) {
                continue;
            }

            $socialProofs[] = [
                'field' => $field,
                'label' => $label,
                'mime_type' => Storage::disk('local')->mimeType($path) ?: 'application/octet-stream',
                'size' => Storage::disk('local')->size($path),
            ];
        }
        $date = Carbon::parse($record->tanggal_pengajuan);

        return view('admin.submission-detail', [
            'adminName' => $request->session()->get('actor_name', 'Admin'),
            'pendingSubmissions' => DB::table('form_pengajuan')->where('status', 'menunggu')->count(),
            'submission' => $record,
            'queueNumber' => str_pad((string) $record->id_pengajuan, 3, '0', STR_PAD_LEFT),
            'submittedDate' => $date->locale('id')->translatedFormat('d M Y'),
            'documentExists' => $documentExists,
            'documentSize' => $documentSize,
            'documentMimeType' => $documentMimeType,
            'workDocuments' => $workDocuments,
            'socialProofs' => $socialProofs,
            'resultExists' => $resultExists,
            'resultDownloadName' => $resultDownloadName,
            'resultRepairRequests' => $resultRepairRequests,
        ]);
    }

    public function downloadAdminSubmissionFile(Request $request, SubmissionDocument $documents, int $submission, string $file, string $mode = 'download')
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);
        abort_unless(in_array($file, [
            'file_karya',
            'file_sk',
            'file_hasil_cek',
            'ss_ig_perpus',
            'ss_ig_cinta_pustaka',
            'ss_tiktok_cinta_pustaka',
        ], true), 404);
        abort_unless(in_array($mode, ['preview', 'download'], true), 404);

        $record = DB::table('form_pengajuan')
            ->where('id_pengajuan', $submission)
            ->first();
        abort_if($record === null, 404);

        $path = $record->{$file};
        abort_unless(is_string($path) && Storage::disk('local')->exists($path), 404);

        $mimeType = $documents->mimeType($path);
        $downloadName = $documents->downloadName(
            $path,
            $file,
            $record->nama_lengkap,
            $record->jenis_pengajuan,
            $record->jenis_pengaju
        );

        if ($mode === 'download') {
            return Storage::disk('local')->download($path, $downloadName, [
                'Content-Type' => $mimeType,
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        abort_unless(in_array($mimeType, [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ], true), 415);

        return Storage::disk('local')->response($path, $downloadName, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    public function handleAdminSubmissionAction(
        Request $request,
        UploadedFileMalwareScanner $malwareScanner,
        int $submission
    ): RedirectResponse {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        $record = DB::table('form_pengajuan')->where('id_pengajuan', $submission)->first();
        abort_if($record === null, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['selesai', 'ditolak'])],
            'alasan_penolakan' => ['required_if:status,ditolak', 'nullable', 'string', 'max:2000'],
            'laporan_hasil' => [
                'exclude_unless:status,selesai',
                Rule::requiredIf(fn (): bool => $request->input('status') === 'selesai'
                    && (! is_string($record->file_hasil_cek) || ! Storage::disk('local')->exists($record->file_hasil_cek))),
                'nullable',
                'bail',
                'file',
                'max:10240',
                new SupportedDocument,
                'mimes:pdf',
            ],
        ], [
            'alasan_penolakan.required_if' => 'Catatan admin wajib diisi jika pengajuan ditolak.',
            'laporan_hasil.required' => 'Unggah laporan hasil pengecekan sebelum memilih Selesai.',
            'laporan_hasil.mimes' => 'Laporan hasil harus berformat PDF.',
            'laporan_hasil.max' => 'Ukuran laporan maksimal 10 MB.',
        ]);

        if ($validated['status'] === 'ditolak' && trim((string) $validated['alasan_penolakan']) === '') {
            throw ValidationException::withMessages([
                'alasan_penolakan' => 'Catatan admin wajib menjelaskan alasan penolakan.',
            ]);
        }

        if ($validated['status'] === 'ditolak') {
            DB::table('form_pengajuan')
                ->where('id_pengajuan', $submission)
                ->update([
                    'status' => 'ditolak',
                    'alasan_penolakan' => trim($validated['alasan_penolakan']),
                ]);

            return redirect()
                ->route('admin.submissions.show', $submission)
                ->with('status_saved', 'Pengajuan ditolak dan alasan telah disimpan.');
        }

        if ($record->status === 'selesai'
            && is_string($record->file_hasil_cek)
            && Storage::disk('local')->exists($record->file_hasil_cek)) {
            return redirect()
                ->route('admin.submissions.show', $submission)
                ->with('status_saved', 'Hasil sudah tersedia. Gunakan Edit Hasil Pengecekan untuk mengganti dokumen.');
        }

        $existingResultAvailable = is_string($record->file_hasil_cek)
            && Storage::disk('local')->exists($record->file_hasil_cek);
        $storedPath = $existingResultAvailable ? $record->file_hasil_cek : null;
        if ($request->hasFile('laporan_hasil')) {
            $malwareScanner->scan($request->file('laporan_hasil'), 'laporan_hasil');
            $storedPath = $request->file('laporan_hasil')->store('hasil-pengecekan/'.$submission, 'local');
            if (! is_string($storedPath) || $storedPath === '') {
                throw new RuntimeException('Laporan hasil gagal disimpan ke penyimpanan.');
            }
        }

        try {
            DB::table('form_pengajuan')
                ->where('id_pengajuan', $submission)
                ->update([
                    'file_hasil_cek' => $storedPath,
                    'status' => 'selesai',
                    'hasil_email_sent_at' => null,
                    'result_notification_read_at' => null,
                ]);
        } catch (Throwable $exception) {
            if (is_string($storedPath) && $storedPath !== $record->file_hasil_cek) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $exception;
        }

        if (is_string($record->file_hasil_cek) && $record->file_hasil_cek !== $storedPath) {
            Storage::disk('local')->delete($record->file_hasil_cek);
        }

        return $this->sendAdminSubmissionResultEmail($submission);
    }

    public function replaceAdminSubmissionResult(
        Request $request,
        UploadedFileMalwareScanner $malwareScanner,
        int $submission
    ): RedirectResponse {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        $record = DB::table('form_pengajuan')->where('id_pengajuan', $submission)->first();
        abort_if($record === null, 404);
        abort_unless(
            $record->status === 'selesai'
                && is_string($record->file_hasil_cek)
                && Storage::disk('local')->exists($record->file_hasil_cek),
            409,
            'Hanya hasil pengecekan yang sudah selesai dan tersedia yang dapat diganti.'
        );
        $validated = $request->validate([
            'hasil_pengganti' => ['required', 'bail', 'file', 'max:10240', new SupportedDocument, 'mimes:pdf'],
        ], [
            'hasil_pengganti.required' => 'Pilih file PDF hasil pengecekan yang baru.',
            'hasil_pengganti.mimes' => 'Hasil pengecekan harus berformat PDF.',
            'hasil_pengganti.max' => 'Ukuran hasil pengecekan maksimal 10 MB.',
        ]);
        $malwareScanner->scan($validated['hasil_pengganti'], 'hasil_pengganti');

        $newPath = $validated['hasil_pengganti']->store('hasil-pengecekan/'.$submission, 'local');
        if (! is_string($newPath) || $newPath === '') {
            throw new RuntimeException('Hasil pengecekan baru gagal disimpan. Dokumen lama tetap digunakan.');
        }

        $changedAt = now();
        try {
            $repairRequestId = DB::transaction(function () use ($request, $record, $submission, $newPath, $changedAt): ?int {
                $currentRecord = DB::table('form_pengajuan')
                    ->where('id_pengajuan', $submission)
                    ->lockForUpdate()
                    ->first();
                abort_if($currentRecord === null, 404);
                abort_unless(
                    $currentRecord->status === 'selesai'
                        && $currentRecord->file_hasil_cek === $record->file_hasil_cek,
                    409,
                    'Hasil pengajuan berubah saat proses penggantian. Muat ulang halaman dan coba lagi.'
                );

                $repairRequest = Schema::hasTable('submission_result_repair_requests')
                    ? DB::table('submission_result_repair_requests')
                        ->where('submission_id', $submission)
                        ->whereIn('status', SubmissionResultRepairService::ACTIVE_STATUSES)
                        ->orderByDesc('id')
                        ->lockForUpdate()
                        ->first()
                    : null;
                if ($repairRequest !== null) {
                    abort_unless(
                        $repairRequest->previous_result_path === $currentRecord->file_hasil_cek,
                        409,
                        'Hasil saat ini berbeda dari dokumen pada permintaan perbaikan. Tinjau kembali permintaan sebelum mengganti hasil.'
                    );
                }

                $updated = DB::table('form_pengajuan')
                    ->where('id_pengajuan', $submission)
                    ->where('status', 'selesai')
                    ->where('file_hasil_cek', $currentRecord->file_hasil_cek)
                    ->update([
                        'file_hasil_cek' => $newPath,
                        'hasil_email_sent_at' => null,
                        'result_notification_read_at' => null,
                    ]);

                abort_unless(
                    $updated === 1,
                    409,
                    'Hasil pengajuan berubah saat proses penggantian. Muat ulang halaman dan coba lagi.'
                );

                DB::table('admin_submission_result_changes')->insert([
                    'submission_id' => $submission,
                    'admin_id' => $request->session()->get('actor_id'),
                    'admin_name' => $request->session()->get('actor_name', 'Admin'),
                    'changed_at' => $changedAt,
                ]);

                if ($repairRequest !== null) {
                    DB::table('submission_result_repair_requests')
                        ->where('id', $repairRequest->id)
                        ->whereIn('status', SubmissionResultRepairService::ACTIVE_STATUSES)
                        ->update([
                            'status' => 'selesai',
                            'replacement_result_path' => $newPath,
                            'admin_id' => $request->session()->get('actor_id'),
                            'admin_name' => $request->session()->get('actor_name', 'Admin'),
                            'completed_at' => $changedAt,
                            'updated_at' => $changedAt,
                        ]);
                    DB::table('submission_result_repair_events')->insert([
                        'repair_request_id' => $repairRequest->id,
                        'actor_role' => 'admin',
                        'actor_id' => $request->session()->get('actor_id'),
                        'actor_name' => $request->session()->get('actor_name', 'Admin'),
                        'action' => 'result_replaced',
                        'note' => 'Dokumen hasil terbaru telah dikirim kepada pengaju.',
                        'created_at' => $changedAt,
                    ]);
                }

                return $repairRequest !== null ? (int) $repairRequest->id : null;
            });
        } catch (Throwable $exception) {
            if (! Storage::disk('local')->delete($newPath)) {
                Log::error('File hasil pengganti gagal dibersihkan setelah transaksi dibatalkan.', [
                    'submission_id' => $submission,
                    'new_path' => $newPath,
                    'exception' => $exception->getMessage(),
                ]);
            }
            throw $exception;
        }

        $oldFileCleanupFailed = $repairRequestId === null
            && ! Storage::disk('local')->delete($record->file_hasil_cek);
        if ($oldFileCleanupFailed) {
            Log::warning('File hasil pengecekan lama gagal dihapus setelah penggantian.', [
                'submission_id' => $submission,
                'old_path' => $record->file_hasil_cek,
            ]);
        }

        $response = $this->sendAdminSubmissionResultEmail($submission, true);

        return $oldFileCleanupFailed
            ? $response->with('result_cleanup_warning', 'Dokumen baru sudah aktif, tetapi file lama gagal dibersihkan. Hubungi administrator.')
            : $response;
    }

    public function retryAdminSubmissionNotification(Request $request, int $submission): RedirectResponse
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        $record = DB::table('form_pengajuan')->where('id_pengajuan', $submission)->first();
        abort_if($record === null, 404);
        abort_unless(
            $record->status === 'selesai'
                && is_string($record->file_hasil_cek)
                && Storage::disk('local')->exists($record->file_hasil_cek),
            409,
            'Hasil pengecekan yang selesai belum tersedia.'
        );
        abort_if($record->hasil_email_sent_at !== null, 409, 'Notifikasi hasil sudah berhasil dikirim.');

        $isReplacement = DB::table('admin_submission_result_changes')
            ->where('submission_id', $submission)
            ->exists();

        return $this->sendAdminSubmissionResultEmail($submission, $isReplacement);
    }

    private function sendAdminSubmissionResultEmail(
        int $submission,
        bool $isReplacement = false,
        ?ConfiguredEmailService $emails = null
    ): RedirectResponse
    {
        $emails ??= app(ConfiguredEmailService::class);
        $record = DB::table('form_pengajuan')->where('id_pengajuan', $submission)->first();
        abort_if($record === null, 404);
        if ($record->hasil_email_sent_at !== null) {
            return redirect()->route('admin.submissions.show', $submission)
                ->with('result_saved', 'Email pemberitahuan hasil sudah berhasil dikirim sebelumnya.');
        }

        $latestChangeId = DB::table('admin_submission_result_changes')
            ->where('submission_id', $submission)
            ->orderByDesc('id')
            ->value('id');
        $isReplacement = $isReplacement && $latestChangeId !== null;
        $template = $isReplacement ? 'result_replacement' : 'result';
        $dedupeKey = $isReplacement
            ? 'result-replacement:'.$submission.':'.$latestChangeId
            : 'result:'.$submission;

        try {
            $queueStatus = $emails->queue(
                $template,
                $record->email,
                [
                    'nama_pengaju' => $record->nama_lengkap,
                    'nomor_pengajuan' => '#SC-'.str_pad((string) $submission, 3, '0', STR_PAD_LEFT),
                    'jenis_pengajuan' => $this->submissionTypeLabel($record->jenis_pengajuan),
                    'judul_karya' => $record->judul_karya,
                ],
                $dedupeKey,
                $submission
            );
        } catch (Throwable $exception) {
            Log::warning('Hasil pengecekan tersimpan, tetapi email notifikasi gagal dimasukkan ke antrean.', [
                'submission_id' => $submission,
                'exception' => $emails->redactCredentials($exception->getMessage()),
            ]);

            return redirect()->route('admin.submissions.show', $submission)
                ->with('result_saved', 'Hasil pengecekan tersimpan, tetapi email notifikasi gagal masuk antrean. Anda dapat mencoba kirim ulang.')
                ->with('notification_failed', true);
        }

        $message = match ($queueStatus) {
            'sent' => 'Email pemberitahuan hasil sudah berhasil dikirim sebelumnya.',
            default => $isReplacement
                ? 'Dokumen hasil diperbarui dan email notifikasi dimasukkan ke antrean.'
                : 'Laporan tersimpan, status menjadi Selesai, dan email notifikasi dimasukkan ke antrean.',
        };

        return redirect()->route('admin.submissions.show', $submission)
            ->with('result_saved', $message);
    }

    private function submissionTypeLabel(?string $type): string
    {
        return match ($type) {
            'proposal' => 'Proposal',
            'skripsi' => 'Skripsi',
            default => 'Belum ditentukan',
        };
    }

    public function exportDashboard(Request $request)
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        [, $startDate, $endDate] = $this->dashboardDateRange($request);
        $rows = $this->applyDashboardDateRange(DB::table('form_pengajuan'), $startDate, $endDate)
            ->orderByDesc('id_pengajuan')
            ->get(['id_pengajuan', 'nama_lengkap', 'nim_nip', 'jenis_pengaju', 'judul_karya', 'status', 'tanggal_pengajuan']);

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['No. Antrean', 'Nama', 'NIM/NIP', 'Jenis Pengaju', 'Judul Karya', 'Status', 'Tanggal Pengajuan']);

            foreach ($rows as $row) {
                fputcsv($output, [
                    (int) $row->id_pengajuan,
                    $row->nama_lengkap,
                    $row->nim_nip,
                    $row->jenis_pengaju,
                    $row->judul_karya,
                    $row->status,
                    $row->tanggal_pengajuan,
                ]);
            }

            fclose($output);
        }, 'silacek-ringkasan.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function dashboardDateRange(Request $request): array
    {
        $filters = $request->validate([
            'period' => ['nullable', Rule::in(['7d', '30d', 'all', 'custom'])],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);
        $period = $filters['period'] ?? 'all';
        $today = Carbon::today();

        if ($period === 'all') {
            return [$period, null, null];
        }

        if ($period === 'custom') {
            $endDate = isset($filters['end_date']) ? Carbon::parse($filters['end_date']) : $today;
            $startDate = isset($filters['start_date']) ? Carbon::parse($filters['start_date']) : $endDate->copy()->subDays(6);

            return [$period, $startDate, $endDate];
        }

        $days = $period === '30d' ? 29 : 6;

        return [$period, $today->copy()->subDays($days), $today];
    }

    private function applyDashboardDateRange($query, ?Carbon $startDate, ?Carbon $endDate)
    {
        if ($startDate) {
            $query->whereDate('tanggal_pengajuan', '>=', $startDate->toDateString());
        }

        if ($endDate) {
            $query->whereDate('tanggal_pengajuan', '<=', $endDate->toDateString());
        }

        return $query;
    }

    public function profile(Request $request, ApplicantProfileService $applicantProfiles): View
    {
        $role = $request->session()->get('actor_role');

        if (in_array($role, ['mahasiswa', 'dosen'], true)) {
            $applicantProfile = $applicantProfiles->forRequest($request);

            return view('profile.edit', [
                'profile' => null,
                'isPortalProfile' => true,
                'isEditing' => $request->boolean('edit'),
                'applicantProfile' => $applicantProfile,
                'profileProofs' => $this->profileProofs($applicantProfile),
                'socialAccounts' => config('services.applicant_profile.social_accounts', []),
            ]);
        }

        abort_unless($role === 'staff', 403);

        $profile = DB::table('registrasi')
            ->where('id_registrasi', $request->session()->get('actor_id'))
            ->firstOrFail();

        $applicantProfile = $applicantProfiles->forRequest($request);

        return view('profile.edit', [
            'profile' => $profile,
            'isPortalProfile' => false,
            'applicantProfile' => $applicantProfile,
            'profileProofs' => $this->profileProofs($applicantProfile),
        ]);
    }

    private function profileProofs(?object $profile): array
    {
        if (! $profile) {
            return [];
        }

        $labels = [
            'ss_ig_perpus' => 'Instagram Perpustakaan',
            'ss_ig_cinta_pustaka' => 'Instagram Cinta Pustaka',
            'ss_tiktok_cinta_pustaka' => 'TikTok Cinta Pustaka',
        ];
        $proofs = [];

        foreach ($labels as $field => $label) {
            $path = $profile->{$field} ?? null;
            if (! is_string($path) || $path === '' || ! Storage::disk('local')->exists($path)) {
                continue;
            }

            $proofs[] = [
                'field' => $field,
                'label' => $label,
                'mime_type' => Storage::disk('local')->mimeType($path) ?: 'application/octet-stream',
                'extension' => strtoupper(pathinfo($path, PATHINFO_EXTENSION)),
            ];
        }

        return $proofs;
    }

    public function profileProof(Request $request, ApplicantProfileService $applicantProfiles, string $proof, string $mode = 'preview'): Response
    {
        abort_unless(in_array($proof, $applicantProfiles->proofFields(), true), 404);
        abort_unless(in_array($mode, ['preview', 'download'], true), 404);

        $profile = $applicantProfiles->forRequest($request);
        $path = $profile->{$proof} ?? null;
        abort_unless(is_string($path) && $path !== '' && Storage::disk('local')->exists($path), 404);

        if ($mode === 'download') {
            return Storage::disk('local')->download($path, basename($path));
        }

        $mimeType = Storage::disk('local')->mimeType($path);
        abort_unless(in_array($mimeType, ['image/jpeg', 'image/png', 'application/pdf'], true), 415);

        return Storage::disk('local')->response($path, basename($path), [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    public function showApplicantProfileCompletion(Request $request, ApplicantProfileService $applicantProfiles): View|RedirectResponse
    {
        if (in_array($request->session()->get('actor_role'), ['admin', 'superadmin'], true)) {
            return redirect()->route('dashboard');
        }

        $actorRole = $request->session()->get('actor_role');
        $actorName = $request->session()->get('actor_name');
        $actorIdentity = $applicantProfiles->identity($request);
        abort_unless(is_string($actorName) && is_string($actorIdentity), 403);

        $profile = $applicantProfiles->forRequest($request);
        if ($actorRole === 'dosen' && is_string($profile->nama_lengkap ?? null)) {
            $actorName = $profile->nama_lengkap;
        }

        if ($actorRole === 'staff') {
            $staff = DB::table('registrasi')
                ->where('id_registrasi', $request->session()->get('actor_id'))
                ->first();
        } else {
            $staff = null;
        }

        return view('profile.complete', [
            'actorName' => $actorName,
            'actorIdentity' => $actorIdentity,
            'actorRole' => $actorRole,
            'profile' => $profile,
            'defaultEmail' => $profile->email ?? ($staff->email ?? ''),
            'defaultPhone' => $profile->no_hp ?? ($staff->no_hp ?? ''),
            'defaultDepartment' => $actorRole === 'dosen'
                ? ApplicantProfileService::DOSEN_INSTITUTION
                : ($profile->jurusan ?? $request->session()->get('actor_jurusan', '')),
            'socialAccounts' => config('services.applicant_profile.social_accounts', []),
            'isComplete' => $applicantProfiles->isComplete($request),
        ]);
    }

    public function saveApplicantProfileCompletion(
        Request $request,
        ApplicantProfileService $applicantProfiles,
        UploadedFileMalwareScanner $malwareScanner
    ): RedirectResponse {
        abort_unless(in_array($request->session()->get('actor_role'), ['staff', 'mahasiswa', 'dosen'], true), 403);

        $role = $request->session()->get('actor_role');
        $identity = $applicantProfiles->identity($request);
        abort_unless(is_string($identity), 403);

        $existing = $applicantProfiles->forRequest($request);
        $rules = [
            'email' => ['required', 'email', 'max:100'],
            'no_hp' => ['required', 'string', 'max:20', 'regex:/^[0-9+()\-\s]{8,20}$/'],
        ];
        if ($role === 'dosen') {
            $rules['nama_lengkap'] = ['required', 'string', 'max:100'];
        } else {
            $rules['jurusan'] = ['required', 'string', 'max:100'];
        }
        $messages = [
            'no_hp.regex' => 'Format nomor HP tidak valid.',
        ];

        foreach ($applicantProfiles->proofFields() as $field) {
            $existingPath = $existing->{$field} ?? null;
            $hasExistingProof = is_string($existingPath) && Storage::disk('local')->exists($existingPath);
            $rules[$field] = [
                Rule::requiredIf(! $hasExistingProof),
                'nullable',
                'bail',
                'file',
                'max:2048',
                'mimes:jpg,jpeg,png',
            ];
            $messages[$field.'.required'] = 'Screenshot bukti follow wajib diunggah.';
            $messages[$field.'.mimes'] = 'Bukti follow harus berupa gambar JPG atau PNG.';
            $messages[$field.'.max'] = 'Ukuran setiap screenshot maksimal 2 MB.';
        }

        $validated = $request->validate($rules, $messages);
        foreach ($applicantProfiles->proofFields() as $field) {
            if ($request->hasFile($field)) {
                $malwareScanner->scan($request->file($field), $field);
            }
        }

        $newPaths = [];
        $oldPathsToDelete = [];

        try {
            $profileData = [
                'actor_role' => $role,
                'actor_identity' => $identity,
                'email' => $validated['email'],
                'no_hp' => $validated['no_hp'],
                'jurusan' => $role === 'dosen'
                    ? ApplicantProfileService::DOSEN_INSTITUTION
                    : $validated['jurusan'],
                'completed_at' => now(),
                'created_at' => $existing->created_at ?? now(),
                'updated_at' => now(),
            ];
            if ($role === 'dosen') {
                $profileData['nama_lengkap'] = trim($validated['nama_lengkap']);
            }

            foreach ($applicantProfiles->proofFields() as $field) {
                if ($request->hasFile($field)) {
                    $path = $request->file($field)->store(
                        'profile-proofs/'.$role.'/'.hash('sha256', $identity),
                        'local'
                    );
                    if (! is_string($path)) {
                        throw new RuntimeException('Bukti profil tidak berhasil disimpan.');
                    }
                    $newPaths[] = $path;
                    $profileData[$field] = $path;
                    if (is_string($existing->{$field} ?? null)) {
                        $oldPathsToDelete[] = $existing->{$field};
                    }
                } else {
                    $existingPath = $existing->{$field} ?? null;
                    if (! is_string($existingPath) || ! Storage::disk('local')->exists($existingPath)) {
                        throw new RuntimeException('Bukti profil belum lengkap.');
                    }
                    $profileData[$field] = $existingPath;
                }
            }

            DB::transaction(function () use ($role, $identity, $profileData): void {
                DB::table('applicant_profiles')->updateOrInsert(
                    ['actor_role' => $role, 'actor_identity' => $identity],
                    $profileData
                );
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($newPaths);

            throw $exception;
        }

        Storage::disk('local')->delete(array_values(array_diff($oldPathsToDelete, $newPaths)));

        $sessionData = [
            'actor_email' => $validated['email'],
            'actor_no_hp' => $validated['no_hp'],
            'actor_jurusan' => $profileData['jurusan'],
        ];
        if ($role === 'dosen') {
            $sessionData['actor_name'] = $profileData['nama_lengkap'];
        }
        $request->session()->put($sessionData);

        if ($request->boolean('return_to_profile')) {
            return redirect()->route('profile.edit')->with('profile_updated', 'Profil berhasil diperbarui.');
        }

        return redirect()->route('dashboard')->with('profile_completed', 'Profil berhasil dilengkapi. Anda sudah dapat menggunakan layanan SILACEK.');
    }

    public function updateProfile(Request $request, ApplicantProfileService $applicantProfiles): RedirectResponse
    {
        abort_unless($request->session()->get('actor_role') === 'staff', 403);

        $registrationId = $request->session()->get('actor_id');
        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:100', 'regex:/^[\p{L} .,\x27-]+$/u'],
            'email' => ['required', 'email', 'max:100', Rule::unique('registrasi', 'email')->ignore($registrationId, 'id_registrasi')],
            'no_hp' => ['required', 'regex:/^628[0-9]{8,12}$/'],
            'jurusan' => ['required', 'string', 'max:100'],
        ], [
            'nama_lengkap.regex' => 'Nama hanya boleh berisi huruf, spasi, titik, koma, apostrof, dan tanda strip.',
            'email.unique' => 'Email sudah digunakan akun lain.',
            'no_hp.regex' => 'Nomor HP tidak valid (contoh: 62XXXXXXXXXXX).',
        ]);

        $applicantProfile = $applicantProfiles->forRequest($request);
        abort_unless($applicantProfile !== null, 403);

        DB::transaction(function () use ($registrationId, $applicantProfile, $validated): void {
            DB::table('registrasi')
                ->where('id_registrasi', $registrationId)
                ->update([
                    'nama_lengkap' => $validated['nama_lengkap'],
                    'email' => $validated['email'],
                    'no_hp' => $validated['no_hp'],
                ]);

            DB::table('applicant_profiles')
                ->where('actor_role', 'staff')
                ->where('actor_identity', $applicantProfile->actor_identity)
                ->update([
                    'email' => $validated['email'],
                    'no_hp' => $validated['no_hp'],
                    'jurusan' => $validated['jurusan'],
                    'updated_at' => now(),
                ]);
        });

        $request->session()->put([
            'actor_name' => $validated['nama_lengkap'],
            'actor_email' => $validated['email'],
            'actor_no_hp' => $validated['no_hp'],
        ]);

        return redirect()->route('profile.edit')->with('profile_updated', 'Profil berhasil diperbarui.');
    }

    public function logout(Request $request, SiakadService $siakad): RedirectResponse
    {
        $token = $request->session()->get('portal_token');
        if (is_string($token) && $token !== '') {
            try {
                $siakad->logout($token);
            } catch (Throwable) {
                Log::warning('Logout Portal gagal; sesi lokal tetap dihapus.');
            }
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Cookie::queue(Cookie::forget('silacek_remember'));

        return redirect()->route('login');
    }

    private function startActorSession(Request $request, string $role, int $id, string $name, string $passwordHash): void
    {
        $request->session()->regenerate();
        $request->session()->put([
            'actor_role' => $role,
            'actor_id' => $id,
            'actor_name' => $name,
        ]);

        if ($request->boolean('remember')) {
            Cookie::queue(cookie(
                'silacek_remember',
                json_encode([
                    'role' => $role,
                    'id' => $id,
                    'password_fingerprint' => hash('sha256', $passwordHash),
                ], JSON_THROW_ON_ERROR),
                60 * 24 * 30,
                '/',
                null,
                $request->isSecure(),
                true,
                false,
                'lax',
            ));
        } else {
            Cookie::queue(Cookie::forget('silacek_remember'));
        }
    }
}