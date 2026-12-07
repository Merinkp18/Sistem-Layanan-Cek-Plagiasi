<?php

namespace App\Providers;

use App\Services\ConfiguredEmailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('components.applicant-user-menu', function (ViewInstance $view): void {
            $request = request();
            $role = $request->session()->get('actor_role');
            $notifications = collect();

            if (
                in_array($role, ['mahasiswa', 'dosen', 'staff'], true)
                && Schema::hasTable('form_pengajuan')
                && Schema::hasColumn('form_pengajuan', 'result_notification_read_at')
            ) {
                $query = DB::table('form_pengajuan')
                    ->where('status', 'selesai')
                    ->whereNotNull('file_hasil_cek')
                    ->where('file_hasil_cek', '<>', '');

                if ($role === 'staff') {
                    $query->where('id_registrasi', $request->session()->get('actor_id'));
                } else {
                    $identityNumber = $request->session()->get('actor_nim_nip');
                    if (is_string($identityNumber) && $identityNumber !== '') {
                        $query->where('nim_nip', $identityNumber);
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                }

                $notifications = $query
                    ->orderByDesc('tanggal_pengajuan')
                    ->get(['id_pengajuan', 'judul_karya', 'tanggal_pengajuan', 'file_hasil_cek', 'result_notification_read_at'])
                    ->filter(fn ($notification): bool => Storage::disk('local')->exists($notification->file_hasil_cek))
                    ->values();
            }

            $view->with([
                'applicantResultNotifications' => $notifications,
                'applicantUnreadResultNotificationCount' => $notifications
                    ->whereNull('result_notification_read_at')
                    ->count(),
            ]);
        });

        View::composer([
            'admin.dashboard',
            'admin.submissions',
            'admin.submission-detail',
            'admin.results',
            'admin.reports',
            'admin.users',
            'admin.email-configuration',
        ], function (ViewInstance $view): void {
            $view->with(
                'pendingRegistrations',
                DB::table('registrasi')->where('status', 'menunggu')->count()
            );
        });

        if (Schema::hasTable('email_settings') && DB::table('email_settings')->exists()) {
            app(ConfiguredEmailService::class)->applyRuntimeConfiguration();
        }

        Queue::before(function (): void {
            if (Schema::hasTable('email_settings') && DB::table('email_settings')->exists()) {
                app(ConfiguredEmailService::class)->applyRuntimeConfiguration();
            }
        });
    }
}
