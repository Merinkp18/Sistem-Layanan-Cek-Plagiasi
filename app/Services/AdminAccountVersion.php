<?php

namespace App\Services;

use stdClass;
use Illuminate\Support\Facades\DB;

class AdminAccountVersion
{
    public function for(stdClass $admin): string
    {
        $snapshot = [
            'id_admin' => (int) $admin->id_admin,
            'nama' => $admin->nama,
            'username' => $admin->username,
            'email' => $admin->email,
            'role' => $admin->role,
            'is_active' => (bool) $admin->is_active,
            'password' => $admin->password,
            'updated_at' => $admin->updated_at,
            'last_activity_id' => DB::table('admin_activity_logs')
                ->where('metadata->target_admin_id', (int) $admin->id_admin)
                ->max('id'),
        ];

        return hash_hmac(
            'sha256',
            json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            (string) config('app.key')
        );
    }
}
