<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminReportController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\StaffPasswordController;
use App\Http\Controllers\AdminEmailConfigurationController;
use App\Http\Controllers\SuperadminController;
use App\Http\Controllers\SuperadminAdminController;
use App\Http\Controllers\AdminPasswordResetController;
use App\Http\Controllers\SubmissionResultRepairController;

Route::redirect('/', '/login');

Route::get('/password/reset/{token}', [StaffPasswordController::class, 'showResetForm'])->name('password.reset');
Route::post('/password/reset', [StaffPasswordController::class, 'reset'])->name('password.update');
Route::get('/admin/password/reset/{token}', [AdminPasswordResetController::class, 'showResetForm'])
    ->name('admin.password.reset');
Route::post('/admin/password/reset', [AdminPasswordResetController::class, 'reset'])
    ->name('admin.password.update');

Route::middleware('guest.actor')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::get('/registrasi', [AuthController::class, 'showRegistration'])->name('registration.create');
    Route::post('/registrasi', [AuthController::class, 'register'])->name('registration.store');
});

Route::middleware('auth.actor')->group(function (): void {
    Route::get('/dashboard', [AuthController::class, 'dashboard'])->middleware('profile.completed')->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/profil/lengkapi', [AuthController::class, 'showApplicantProfileCompletion'])
        ->name('applicant-profile.complete');
    Route::post('/profil/lengkapi', [AuthController::class, 'saveApplicantProfileCompletion'])
        ->name('applicant-profile.complete.store');
});

Route::middleware('auth.admin')->group(function (): void {
    Route::get('/admin/konfigurasi-email', [AdminEmailConfigurationController::class, 'index'])->name('admin.email.index');
    Route::post('/admin/konfigurasi-email/smtp', [AdminEmailConfigurationController::class, 'saveSettings'])->name('admin.email.smtp');
    Route::post('/admin/konfigurasi-email/test', [AdminEmailConfigurationController::class, 'sendTest'])->name('admin.email.test');
    Route::post('/admin/konfigurasi-email/template/{template}', [AdminEmailConfigurationController::class, 'saveTemplate'])
        ->where('template', 'submission|staff_approval|staff_rejection|result|result_replacement|result_repair_status')
        ->name('admin.email.template');
    Route::get('/admin/pengajuan', [AuthController::class, 'adminSubmissions'])->name('admin.submissions.index');
    Route::get('/admin/arsip-hasil', [AuthController::class, 'adminResultArchive'])->name('admin.results.index');
    Route::get('/admin/pengguna', [AuthController::class, 'adminUsers'])->name('admin.users.index');
    Route::post('/admin/pengguna/{registration}/setujui', [AuthController::class, 'approveAdminUser'])
        ->whereNumber('registration')
        ->name('admin.users.approve');
    Route::post('/admin/pengguna/{registration}/tolak', [AuthController::class, 'rejectAdminUser'])
        ->whereNumber('registration')
        ->name('admin.users.reject');
    Route::post('/admin/pengguna/{registration}/notifikasi', [AuthController::class, 'resendAdminUserApprovalNotification'])
        ->whereNumber('registration')
        ->name('admin.users.notification');
    Route::post('/admin/pengguna/{registration}/reset-password', [StaffPasswordController::class, 'sendResetLink'])
        ->whereNumber('registration')
        ->name('admin.users.password-reset');
    Route::get('/admin/laporan', [AdminReportController::class, 'index'])->name('admin.reports.index');
    Route::post('/admin/laporan/unduh', [AdminReportController::class, 'download'])->name('admin.reports.download');
    Route::get('/admin/pengajuan/{submission}', [AuthController::class, 'adminSubmissionDetail'])
        ->whereNumber('submission')
        ->name('admin.submissions.show');
    Route::post('/admin/pengajuan/{submission}/status', [AuthController::class, 'handleAdminSubmissionAction'])
        ->whereNumber('submission')
        ->name('admin.submissions.status');
    Route::post('/admin/pengajuan/{submission}/hasil', [AuthController::class, 'replaceAdminSubmissionResult'])
        ->whereNumber('submission')
        ->name('admin.submissions.result.replace');
    Route::post('/admin/pengajuan/{submission}/notifikasi', [AuthController::class, 'retryAdminSubmissionNotification'])
        ->whereNumber('submission')
        ->name('admin.submissions.notification');
    Route::get('/admin/pengajuan/{submission}/file/{file}/{mode?}', [AuthController::class, 'downloadAdminSubmissionFile'])
        ->whereNumber('submission')
        ->where('file', 'file_karya|file_sk|file_hasil_cek|ss_ig_perpus|ss_ig_cinta_pustaka|ss_tiktok_cinta_pustaka')
        ->where('mode', 'preview|download')
        ->name('admin.submissions.file');
    Route::get('/admin/dashboard/export', [AuthController::class, 'exportDashboard'])->name('admin.dashboard.export');
});

Route::middleware('auth.superadmin')->prefix('superadmin')->name('superadmin.')->group(function (): void {
    Route::get('/dashboard', [SuperadminController::class, 'dashboard'])->name('dashboard');
    Route::get('/admins', [SuperadminAdminController::class, 'index'])->name('admins.index');
    Route::post('/admins', [SuperadminAdminController::class, 'store'])->name('admins.store');
    Route::put('/admins/{admin}', [SuperadminAdminController::class, 'update'])
        ->whereNumber('admin')
        ->name('admins.update');
    Route::patch('/admins/{admin}/status', [SuperadminAdminController::class, 'toggleStatus'])
        ->whereNumber('admin')
        ->name('admins.status');
    Route::post('/admins/{admin}/password', [SuperadminAdminController::class, 'resetPasswordDirectly'])
        ->whereNumber('admin')
        ->name('admins.password.update');
    Route::post('/admins/{admin}/password-reset', [SuperadminAdminController::class, 'sendPasswordResetLink'])
        ->whereNumber('admin')
        ->name('admins.password-reset');
});

Route::middleware(['auth.submitter', 'profile.completed'])->group(function (): void {
    Route::get('/pengajuan', [SubmissionController::class, 'create'])->name('pengajuan.create');
    Route::post('/pengajuan', [SubmissionController::class, 'store'])->name('pengajuan.store');
    Route::get('/pengecekan-saya', [SubmissionController::class, 'index'])->name('pengecekan-saya.index');
    Route::post('/pengecekan-saya/notifikasi-hasil/baca-semua', [SubmissionController::class, 'markAllResultNotificationsRead'])
        ->name('pengecekan-saya.result-notifications.read-all');
    Route::redirect('/riwayat-saya', '/pengecekan-saya')->name('riwayat-saya.index');
    Route::get('/profil', [AuthController::class, 'profile'])->name('profile.edit');
    Route::put('/profil', [AuthController::class, 'updateProfile'])->name('profile.update');
    Route::get('/profil/bukti/{proof}/{mode?}', [AuthController::class, 'profileProof'])
        ->where('proof', 'ss_ig_perpus|ss_ig_cinta_pustaka|ss_tiktok_cinta_pustaka')
        ->where('mode', 'preview|download')
        ->name('profile.proof');
    Route::get('/pengecekan-saya/{submission}/file/{file}', [SubmissionController::class, 'download'])
        ->whereNumber('submission')
        ->name('pengecekan-saya.file');
    Route::post('/pengecekan-saya/{submission}/notifikasi-hasil/dismiss', [SubmissionController::class, 'dismissResultNotification'])
        ->whereNumber('submission')
        ->name('pengecekan-saya.result-notification.dismiss');
    Route::post('/pengecekan-saya/{submission}/perbaikan-hasil', [SubmissionResultRepairController::class, 'store'])
        ->whereNumber('submission')
        ->name('pengecekan-saya.result-repairs.store');
});
