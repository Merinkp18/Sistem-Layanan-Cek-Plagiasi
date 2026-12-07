<?php

namespace App\Http\Controllers;

use App\Models\StaffAccount;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;
use Throwable;

class StaffPasswordController extends Controller
{
    public function sendResetLink(Request $request, int $registration): RedirectResponse
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        $staff = StaffAccount::query()->findOrFail($registration);
        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['log', 'array'], true)) {
            Log::warning('Tautan reset password akun staf tidak dikirim karena mailer tidak mengirim email.', [
                'registration_id' => $registration,
                'mailer' => $mailer,
            ]);

            return redirect()->route('admin.users.index', ['tab' => 'staff'])
                ->with('approval_warning', 'Email reset password tidak dikirim karena mailer aplikasi tidak mengirim email. Periksa konfigurasi email lalu coba lagi.');
        }

        try {
            $status = Password::broker('staff')->sendResetLink(['email' => $staff->email]);
        } catch (Throwable $exception) {
            DB::table(config('auth.passwords.staff.table'))
                ->where('email', $staff->email)
                ->delete();

            Log::warning('Gagal mengirim tautan reset password akun staf.', [
                'registration_id' => $registration,
                'exception_type' => $exception::class,
            ]);

            return redirect()->route('admin.users.index', ['tab' => 'staff'])
                ->with('approval_warning', 'Email reset password gagal dikirim. Silakan coba kirim ulang.');
        }

        if ($status === Password::RESET_LINK_SENT) {
            return redirect()->route('admin.users.index', ['tab' => 'staff'])
                ->with('status', 'Tautan reset password berhasil dikirim ke '.$staff->email.'.');
        }

        if ($status === Password::RESET_THROTTLED) {
            return redirect()->route('admin.users.index', ['tab' => 'staff'])
                ->with('approval_warning', 'Permintaan reset baru saja dikirim. Tunggu sebentar sebelum meminta tautan baru.');
        }

        return redirect()->route('admin.users.index', ['tab' => 'staff'])
            ->with('approval_error', 'Tautan reset tidak dapat dikirim karena akun staf sudah tidak tersedia atau belum disetujui.');
    }

    public function showResetForm(string $token): View
    {
        return view('auth.staff-password-reset', [
            'token' => $token,
            'email' => request()->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $status = Password::broker('staff')->reset(
            $validated,
            function (StaffAccount $staff, string $password): void {
                $staff->forceFill(['password' => Hash::make($password)])->save();
                event(new PasswordReset($staff));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')
                ->with('status', 'Password akun staf berhasil diubah. Silakan masuk menggunakan password baru.');
        }

        return back()
            ->withInput(['email' => $validated['email']])
            ->withErrors([
                'email' => $status === Password::INVALID_USER
                    ? 'Akun staf tidak ditemukan atau belum disetujui.'
                    : 'Tautan reset password tidak valid atau sudah kedaluwarsa. Minta admin mengirimkan tautan baru.',
            ]);
    }
}
