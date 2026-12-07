<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ApplicantProfileService
{
    public const DOSEN_INSTITUTION = 'UIN Siber Syekh Nurjati Cirebon';

    private const PROOF_FIELDS = [
        'ss_ig_perpus',
        'ss_ig_cinta_pustaka',
        'ss_tiktok_cinta_pustaka',
    ];

    public function identity(Request $request): ?string
    {
        $role = $request->session()->get('actor_role');

        if ($role === 'staff') {
            $identity = DB::table('registrasi')
                ->where('id_registrasi', $request->session()->get('actor_id'))
                ->value('nip');

            return is_string($identity) && $identity !== '' ? $identity : null;
        }

        if (in_array($role, ['mahasiswa', 'dosen'], true)) {
            $identity = $request->session()->get('actor_nim_nip');

            return is_string($identity) && $identity !== '' ? $identity : null;
        }

        return null;
    }

    public function forRequest(Request $request): ?object
    {
        $role = $request->session()->get('actor_role');
        $identity = $this->identity($request);

        if (! is_string($role) || ! is_string($identity)) {
            return null;
        }

        return DB::table('applicant_profiles')
            ->where('actor_role', $role)
            ->where('actor_identity', $identity)
            ->first();
    }

    public function isComplete(Request $request): bool
    {
        $profile = $this->forRequest($request);
        if (! $profile || ! $profile->completed_at) {
            return false;
        }

        foreach (self::PROOF_FIELDS as $field) {
            $path = $profile->{$field} ?? null;
            if (! is_string($path) || ! Storage::disk('local')->exists($path)) {
                return false;
            }
        }

        return ($request->session()->get('actor_role') !== 'dosen'
                || (is_string($profile->nama_lengkap ?? null)
                    && trim($profile->nama_lengkap) !== ''
                    && $profile->jurusan === self::DOSEN_INSTITUTION))
            && is_string($profile->email) && $profile->email !== ''
            && is_string($profile->no_hp) && $profile->no_hp !== ''
            && is_string($profile->jurusan) && $profile->jurusan !== '';
    }

    public function proofFields(): array
    {
        return self::PROOF_FIELDS;
    }
}
