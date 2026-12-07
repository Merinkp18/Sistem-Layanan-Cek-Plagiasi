<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

class RememberedActorSession
{
    public function isAuthenticated(Request $request): bool
    {
        $role = $request->session()->get('actor_role');

        if ($role === 'staff') {
            return $request->session()->has('actor_id')
                && DB::table('registrasi')
                    ->where('id_registrasi', $request->session()->get('actor_id'))
                    ->where('status', 'disetujui')
                    ->exists();
        }

        if (in_array($role, ['admin', 'superadmin'], true)) {
            $id = filter_var($request->session()->get('actor_id'), FILTER_VALIDATE_INT);

            return $id !== false
                && $id > 0
                && DB::table('admin')
                    ->where('id_admin', $id)
                    ->where('role', $role)
                    ->where('is_active', true)
                    ->exists();
        }

        return in_array($role, ['mahasiswa', 'dosen'], true)
            && is_string($request->session()->get('actor_nim_nip'))
            && is_string($request->session()->get('portal_token'));
    }

    public function restore(Request $request): bool
    {
        if ($this->isAuthenticated($request)) {
            return true;
        }

        $remembered = json_decode((string) $request->cookie('silacek_remember'), true);

        if (! is_array($remembered)) {
            return false;
        }

        $role = $remembered['role'] ?? null;
        $id = filter_var($remembered['id'] ?? null, FILTER_VALIDATE_INT);
        $fingerprint = $remembered['password_fingerprint'] ?? null;

        if (! in_array($role, ['admin', 'superadmin', 'staff'], true) || $id === false || $id < 1 || ! is_string($fingerprint)) {
            Cookie::queue(Cookie::forget('silacek_remember'));

            return false;
        }

        if (in_array($role, ['admin', 'superadmin'], true)) {
            $actor = DB::table('admin')
                ->where('id_admin', $id)
                ->where('role', $role)
                ->where('is_active', true)
                ->first();
            $name = $actor->nama ?? null;
        } else {
            $actor = DB::table('registrasi')
                ->where('id_registrasi', $id)
                ->where('status', 'disetujui')
                ->first();
            $name = $actor->nama_lengkap ?? null;
        }

        if (! $actor || ! hash_equals($fingerprint, hash('sha256', $actor->password))) {
            Cookie::queue(Cookie::forget('silacek_remember'));

            return false;
        }

        $request->session()->regenerate();
        $request->session()->put([
            'actor_role' => $role,
            'actor_id' => $id,
            'actor_name' => $name,
        ]);

        return true;
    }
}