<?php

namespace App\Http\Controllers;

use App\Models\AdminAccount;
use App\Services\AdminActivityLogger;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class AdminPasswordResetController extends Controller
{
    public function showResetForm(string $token): View
    {
        return view('auth.admin-password-reset', [
            'token' => $token,
            'email' => request()->query('email', ''),
        ]);
    }

    public function reset(Request $request, AdminActivityLogger $activity): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
        ]);

        $status = Password::broker('admin_accounts')->reset(
            $validated,
            function (AdminAccount $admin, string $password) use ($activity): void {
                DB::transaction(function () use ($admin, $password, $activity): void {
                    $record = DB::table('admin')
                        ->where('id_admin', $admin->getKey())
                        ->where('role', 'admin')
                        ->lockForUpdate()
                        ->first();

                    abort_if($record === null, 404);

                    DB::table('admin')
                        ->where('id_admin', $admin->getKey())
                        ->where('role', 'admin')
                        ->update([
                            'password' => Hash::make($password),
                            'updated_at' => now(),
                        ]);
                    $activity->logAdminPasswordReset((int) $record->id_admin, $record->nama);
                });

                event(new PasswordReset($admin));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')
                ->with('status', 'Password akun Admin berhasil diubah. Silakan masuk menggunakan password baru.');
        }

        return back()
            ->withInput(['email' => $validated['email']])
            ->withErrors([
                'email' => $status === Password::INVALID_USER
                    ? 'Akun Admin tidak ditemukan.'
                    : 'Tautan reset password tidak valid atau sudah kedaluwarsa. Minta Superadmin mengirimkan tautan baru.',
            ]);
    }
}
