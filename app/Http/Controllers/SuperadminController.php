<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SuperadminController extends Controller
{
    public function dashboard(Request $request): View
    {
        $adminStats = DB::table('admin')
            ->where('role', 'admin')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active')
            ->selectRaw('SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive')
            ->first();

        $recentActivities = DB::table('admin_activity_logs')
            ->where('actor_role', 'superadmin')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get(['admin_name', 'action', 'metadata', 'created_at'])
            ->map(function (object $activity): object {
                $metadata = json_decode((string) $activity->metadata, true);
                $metadata = is_array($metadata) ? $metadata : [];

                $activity->description = match ($activity->action) {
                    'superadmin.admin.created' => 'Menambahkan Admin '.($metadata['username'] ?? ''),
                    'superadmin.admin.updated' => 'Memperbarui informasi Admin '.data_get($metadata, 'after.username', ''),
                    'superadmin.admin.activated' => 'Mengaktifkan akun Admin',
                    'superadmin.admin.deactivated' => 'Menonaktifkan akun Admin',
                    'superadmin.admin.password_reset_requested' => 'Mengirim tautan reset password Admin',
                    default => 'Aktivitas pengelolaan Admin',
                };

                return $activity;
            });

        return view('superadmin.dashboard', [
            'actorName' => $request->session()->get('actor_name', 'Superadmin'),
            'adminStats' => [
                'total' => (int) ($adminStats->total ?? 0),
                'active' => (int) ($adminStats->active ?? 0),
                'inactive' => (int) ($adminStats->inactive ?? 0),
            ],
            'recentActivities' => $recentActivities,
        ]);
    }

}
