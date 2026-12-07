<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminActivityLogger
{
    public function logSuperadmin(
        Request $request,
        string $action,
        int $targetAdminId,
        array $metadata
    ): void {
        DB::table('admin_activity_logs')->insert([
            'admin_id' => $request->session()->get('actor_id'),
            'admin_name' => mb_substr((string) $request->session()->get('actor_name', 'Superadmin'), 0, 150),
            'actor_role' => 'superadmin',
            'action' => $action,
            'submission_id' => null,
            'before_status' => null,
            'after_status' => null,
            'before_result_file' => null,
            'after_result_file' => null,
            'metadata' => json_encode([
                'target_admin_id' => $targetAdminId,
                ...$metadata,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
            'created_at' => now(),
        ]);
    }

    public function logAdminPasswordReset(int $adminId, string $adminName): void
    {
        DB::table('admin_activity_logs')->insert([
            'admin_id' => $adminId,
            'admin_name' => mb_substr($adminName, 0, 150),
            'actor_role' => 'admin',
            'action' => 'admin.password_reset.completed',
            'submission_id' => null,
            'before_status' => null,
            'after_status' => null,
            'before_result_file' => null,
            'after_result_file' => null,
            'metadata' => json_encode([
                'target_admin_id' => $adminId,
                'method' => 'email_link',
            ], JSON_THROW_ON_ERROR),
            'ip_address' => null,
            'user_agent' => null,
            'created_at' => now(),
        ]);
    }
}
