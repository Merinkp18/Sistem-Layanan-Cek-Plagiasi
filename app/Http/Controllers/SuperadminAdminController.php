<?php

namespace App\Http\Controllers;

use App\Exceptions\AdminAccountConflictException;
use App\Services\AdminAccountVersion;
use App\Services\AdminActivityLogger;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;
use Throwable;

class SuperadminAdminController extends Controller
{
    public function index(Request $request, AdminAccountVersion $versions): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);
        $search = trim($filters['search'] ?? '');
        $query = DB::table('admin')
            ->where('role', 'admin')
            ->select(['id_admin', 'nama', 'username', 'email', 'role', 'is_active', 'created_at', 'updated_at', 'password'])
            ->orderBy('nama')
            ->orderBy('id_admin');

        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->where('nama', 'like', '%'.$search.'%')
                    ->orWhere('username', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        if (($filters['status'] ?? '') === 'active') {
            $query->where('is_active', true);
        } elseif (($filters['status'] ?? '') === 'inactive') {
            $query->where('is_active', false);
        }

        $admins = $query->paginate(10)->withQueryString();
        foreach ($admins as $admin) {
            $admin->version = $versions->for($admin);
        }

        return view('superadmin.admins', [
            'actorName' => $request->session()->get('actor_name', 'Superadmin'),
            'admins' => $admins,
            'search' => $search,
            'statusFilter' => $filters['status'] ?? '',
        ]);
    }

    public function store(Request $request, AdminActivityLogger $activity): RedirectResponse
    {
        $input = $this->normalizedInput($request);
        $validated = Validator::make($input, [
            'nama' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50', 'unique:admin,username'],
            'email' => ['nullable', 'email', 'max:100', 'unique:admin,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ], [
            'username.unique' => 'Username sudah digunakan.',
            'email.unique' => 'Email sudah digunakan.',
        ])->validate();

        try {
            $adminId = DB::transaction(function () use ($validated, $request, $activity): int {
                $adminId = (int) DB::table('admin')->insertGetId([
                    'nama' => $validated['nama'],
                    'username' => $validated['username'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                    'role' => 'admin',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ], 'id_admin');

                $activity->logSuperadmin($request, 'superadmin.admin.created', $adminId, [
                    'nama' => $validated['nama'],
                    'username' => $validated['username'],
                    'email' => $validated['email'],
                ]);

                return $adminId;
            });
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            return back()->withInput($request->except(['password', 'password_confirmation']))
                ->withErrors(['username' => 'Username atau email sudah digunakan.']);
        }

        return redirect()->route('superadmin.admins.index')
            ->with('status', 'Akun Admin berhasil ditambahkan.');
    }

    public function update(
        Request $request,
        int $admin,
        AdminAccountVersion $versions,
        AdminActivityLogger $activity
    ): RedirectResponse|\Illuminate\Http\Response {
        $input = $this->normalizedInput($request);
        $validated = Validator::make($input, [
            'nama' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50', Rule::unique('admin', 'username')->ignore($admin, 'id_admin')],
            'email' => ['nullable', 'email', 'max:100', Rule::unique('admin', 'email')->ignore($admin, 'id_admin')],
            'version' => ['required', 'string', 'size:64'],
            'target_admin_id' => ['required', 'integer', Rule::in([$admin])],
        ], [
            'username.unique' => 'Username sudah digunakan.',
            'email.unique' => 'Email sudah digunakan.',
        ])->validate();

        try {
            DB::transaction(function () use ($admin, $validated, $request, $versions, $activity): void {
                $record = DB::table('admin')
                    ->where('id_admin', $admin)
                    ->where('role', 'admin')
                    ->lockForUpdate()
                    ->first();

                if ($record === null) {
                    abort(404);
                }

                $this->assertCurrentVersion($record, $validated['version'], $versions);
                $before = [
                    'nama' => $record->nama,
                    'username' => $record->username,
                    'email' => $record->email,
                ];
                $updated = DB::table('admin')
                    ->where('id_admin', $admin)
                    ->where('role', 'admin')
                    ->update([
                        'nama' => $validated['nama'],
                        'username' => $validated['username'],
                        'email' => $validated['email'],
                        'updated_at' => now(),
                    ]);

                if ($updated !== 1) {
                    throw new AdminAccountConflictException();
                }

                $activity->logSuperadmin($request, 'superadmin.admin.updated', $admin, [
                    'before' => $before,
                    'after' => [
                        'nama' => $validated['nama'],
                        'username' => $validated['username'],
                        'email' => $validated['email'],
                    ],
                ]);
            });
        } catch (AdminAccountConflictException) {
            return $this->conflictResponse();
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            return back()->withInput()
                ->withErrors(['username' => 'Username atau email sudah digunakan.']);
        }

        return redirect()->route('superadmin.admins.index')
            ->with('status', 'Informasi akun Admin berhasil diperbarui.');
    }

    public function toggleStatus(
        Request $request,
        int $admin,
        AdminAccountVersion $versions,
        AdminActivityLogger $activity
    ): RedirectResponse|\Illuminate\Http\Response {
        $validated = $request->validate([
            'version' => ['required', 'string', 'size:64'],
        ]);

        try {
            $isActive = DB::transaction(function () use ($admin, $validated, $request, $versions, $activity): bool {
                $record = DB::table('admin')
                    ->where('id_admin', $admin)
                    ->where('role', 'admin')
                    ->lockForUpdate()
                    ->first();

                if ($record === null) {
                    abort(404);
                }

                $this->assertCurrentVersion($record, $validated['version'], $versions);
                $isActive = ! (bool) $record->is_active;
                $updated = DB::table('admin')
                    ->where('id_admin', $admin)
                    ->where('role', 'admin')
                    ->update([
                        'is_active' => $isActive,
                        'updated_at' => now(),
                    ]);

                if ($updated !== 1) {
                    throw new AdminAccountConflictException();
                }

                $activity->logSuperadmin(
                    $request,
                    $isActive ? 'superadmin.admin.activated' : 'superadmin.admin.deactivated',
                    $admin,
                    ['is_active' => $isActive]
                );

                return $isActive;
            });
        } catch (AdminAccountConflictException) {
            return $this->conflictResponse();
        }

        return redirect()->route('superadmin.admins.index')
            ->with('status', $isActive ? 'Akun Admin berhasil diaktifkan.' : 'Akun Admin berhasil dinonaktifkan.');
    }

    public function sendPasswordResetLink(
        Request $request,
        int $admin,
        AdminAccountVersion $versions,
        AdminActivityLogger $activity
    ): RedirectResponse|\Illuminate\Http\Response {
        $validated = $request->validate([
            'version' => ['required', 'string', 'size:64'],
        ]);
        try {
            $record = DB::transaction(function () use ($admin, $validated, $versions): object {
                $record = DB::table('admin')
                    ->where('id_admin', $admin)
                    ->where('role', 'admin')
                    ->lockForUpdate()
                    ->first();

                abort_if($record === null, 404);
                $this->assertCurrentVersion($record, $validated['version'], $versions);

                return $record;
            });
        } catch (AdminAccountConflictException) {
            return $this->conflictResponse();
        }

        if (! is_string($record->email) || trim($record->email) === '') {
            return back()->with('error', 'Akun Admin belum memiliki email untuk menerima tautan reset password.');
        }

        if (in_array((string) config('mail.default'), ['log', 'array'], true)) {
            return back()->with('error', 'Mailer aplikasi belum mengirim email. Periksa konfigurasi email sebelum meminta reset password.');
        }

        try {
            $status = Password::broker('admin_accounts')->sendResetLink(['email' => $record->email]);
        } catch (Throwable $exception) {
            DB::table('admin_password_reset_tokens')->where('email', $record->email)->delete();
            Log::warning('Gagal mengirim tautan reset password akun Admin.', [
                'admin_id' => $admin,
                'exception_type' => $exception::class,
            ]);

            return back()->with('error', 'Email reset password gagal dikirim. Silakan coba lagi.');
        }

        if ($status === Password::RESET_LINK_SENT) {
            DB::transaction(function () use ($request, $activity, $admin, $record): void {
                $activity->logSuperadmin($request, 'superadmin.admin.password_reset_requested', $admin, [
                    'email' => $record->email,
                ]);
            });

            return back()->with('status', 'Tautan reset password dikirim ke '.$record->email.'.');
        }

        if ($status === Password::RESET_THROTTLED) {
            return back()->with('error', 'Permintaan reset baru saja dikirim. Tunggu sebentar sebelum meminta tautan baru.');
        }

        return back()->with('error', 'Tautan reset password tidak dapat dibuat. Pastikan akun Admin memiliki email yang valid.');
    }

    public function resetPasswordDirectly(
        Request $request,
        int $admin,
        AdminAccountVersion $versions,
        AdminActivityLogger $activity
    ): RedirectResponse|\Illuminate\Http\Response {
        $validated = $request->validate([
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
            'version' => ['required', 'string', 'size:64'],
            'target_admin_id' => ['required', 'integer', Rule::in([$admin])],
        ], [
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        try {
            DB::transaction(function () use ($admin, $validated, $request, $versions, $activity): void {
                $record = DB::table('admin')
                    ->where('id_admin', $admin)
                    ->where('role', 'admin')
                    ->lockForUpdate()
                    ->first();

                abort_if($record === null, 404);
                $this->assertCurrentVersion($record, $validated['version'], $versions);

                $updated = DB::table('admin')
                    ->where('id_admin', $admin)
                    ->where('role', 'admin')
                    ->update([
                        'password' => Hash::make($validated['password']),
                        'updated_at' => now(),
                    ]);

                if ($updated !== 1) {
                    throw new AdminAccountConflictException();
                }

                $activity->logSuperadmin($request, 'superadmin.admin.password_reset', $admin, [
                    'method' => 'superadmin_direct',
                ]);
            });
        } catch (AdminAccountConflictException) {
            return $this->conflictResponse();
        }

        return redirect()->route('superadmin.admins.index')
            ->with('status', 'Password Admin berhasil diatur ulang.');
    }

    private function normalizedInput(Request $request): array
    {
        $input = $request->all();
        $input['nama'] = trim((string) ($input['nama'] ?? ''));
        $input['username'] = trim((string) ($input['username'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        $input['email'] = $email === '' ? null : mb_strtolower($email);

        return $input;
    }

    private function assertCurrentVersion(object $record, string $expected, AdminAccountVersion $versions): void
    {
        if (! hash_equals($versions->for($record), $expected)) {
            throw new AdminAccountConflictException();
        }
    }

    private function conflictResponse(): \Illuminate\Http\Response
    {
        return response()->view('superadmin.conflict', [
            'actorName' => request()->session()->get('actor_name', 'Superadmin'),
        ], 409);
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = (string) $exception->getCode();
        $message = strtolower($exception->getMessage());

        return in_array($sqlState, ['23000', '23505'], true)
            || (str_contains($message, 'unique') && str_contains($message, 'constraint'));
    }
}
