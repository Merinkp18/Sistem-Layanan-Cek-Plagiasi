<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Console\Command;
use Tests\TestCase;

class PortalLoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('admin', function (Blueprint $table): void {
            $table->increments('id_admin');
            $table->string('nama', 100);
            $table->string('username', 50)->unique();
            $table->string('password');
            $table->string('role', 20)->default('admin');
            $table->boolean('is_active')->default(true);
            $table->string('email')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('registrasi', function (Blueprint $table): void {
            $table->increments('id_registrasi');
            $table->string('nama_lengkap');
            $table->string('nip')->unique();
            $table->string('email')->unique();
            $table->string('no_hp');
            $table->string('password');
            $table->string('status');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('applicant_profiles', function (Blueprint $table): void {
            $table->id();
            $table->string('actor_role', 20);
            $table->string('actor_identity', 100);
            $table->string('nama_lengkap', 100)->nullable();
            $table->string('email', 100);
            $table->string('no_hp', 20);
            $table->string('jurusan', 100);
            $table->string('ss_ig_perpus');
            $table->string('ss_ig_cinta_pustaka');
            $table->string('ss_tiktok_cinta_pustaka');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['actor_role', 'actor_identity']);
        });

        Config::set('services.siakad.base_url', 'https://portal.example.test');
        Config::set('services.siakad.timeout', 10);
        Config::set('services.siakad.profile_fields', [
            'name' => 'data.nama',
            'identity' => 'data.nomor_induk',
            'department' => 'data.program',
            'role' => 'data.jenis',
        ]);
        Config::set('services.siakad.profile_roles', [
            'mahasiswa' => 'M',
            'dosen' => 'D',
        ]);
    }

    public function test_admin_account_is_checked_before_portal(): void
    {
        DB::table('admin')->insert([
            'nama' => 'Admin',
            'username' => 'admin-user',
            'password' => Hash::make('admin-password'),
        ]);
        Http::preventStrayRequests();

        $this->post(route('login.store'), [
            'identifier' => 'admin-user',
            'password' => 'admin-password',
        ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('actor_role', 'admin');

        Http::assertNothingSent();
    }

    public function test_superadmin_login_uses_the_role_stored_in_the_admin_table(): void
    {
        DB::table('admin')->insert([
            'nama' => 'Superadmin',
            'username' => 'superadmin-user',
            'password' => Hash::make('superadmin-password'),
            'role' => 'superadmin',
            'is_active' => true,
        ]);
        Http::preventStrayRequests();

        $this->post(route('login.store'), [
            'identifier' => 'superadmin-user',
            'password' => 'superadmin-password',
        ])
            ->assertRedirect(route('superadmin.dashboard'))
            ->assertSessionHas('actor_role', 'superadmin');

        $this->get(route('superadmin.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Superadmin')
            ->assertSee(route('superadmin.admins.index'), false);

        Http::assertNothingSent();
    }

    public function test_inactive_admin_account_cannot_log_in(): void
    {
        DB::table('admin')->insert([
            'nama' => 'Admin Nonaktif',
            'username' => 'inactive-admin',
            'password' => Hash::make('admin-password'),
            'role' => 'admin',
            'is_active' => false,
        ]);
        Http::preventStrayRequests();

        $this->post(route('login.store'), [
            'identifier' => 'inactive-admin',
            'password' => 'admin-password',
        ])
            ->assertSessionHasErrors('login')
            ->assertSessionMissing('actor_role');

        Http::assertNothingSent();
    }

    public function test_admin_and_superadmin_routes_reject_the_other_role(): void
    {
        $adminId = DB::table('admin')->insertGetId([
            'nama' => 'Admin',
            'username' => 'admin-role',
            'password' => Hash::make('admin-password'),
            'role' => 'admin',
            'is_active' => true,
        ]);
        $superadminId = DB::table('admin')->insertGetId([
            'nama' => 'Superadmin',
            'username' => 'superadmin-role',
            'password' => Hash::make('superadmin-password'),
            'role' => 'superadmin',
            'is_active' => true,
        ]);

        $this->withSession([
            'actor_role' => 'superadmin',
            'actor_id' => $superadminId,
            'actor_name' => 'Superadmin',
        ])->get(route('admin.submissions.index'))->assertForbidden();

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => $adminId,
            'actor_name' => 'Admin',
        ])->get(route('superadmin.dashboard'))->assertForbidden();
    }

    public function test_an_admin_session_is_rejected_after_account_is_disabled_or_role_changes(): void
    {
        $passwordHash = Hash::make('admin-password');
        $adminId = DB::table('admin')->insertGetId([
            'nama' => 'Admin',
            'username' => 'session-admin',
            'password' => $passwordHash,
            'role' => 'admin',
            'is_active' => true,
        ]);
        $session = [
            'actor_role' => 'admin',
            'actor_id' => $adminId,
            'actor_name' => 'Admin',
        ];

        $this->withSession($session);
        DB::table('admin')->where('id_admin', $adminId)->update(['is_active' => false]);
        $this->withCookie('silacek_remember', json_encode([
            'role' => 'admin',
            'id' => $adminId,
            'password_fingerprint' => hash('sha256', $passwordHash),
        ], JSON_THROW_ON_ERROR))
            ->get(route('admin.submissions.index'))
            ->assertRedirect(route('login'));

        DB::table('admin')->where('id_admin', $adminId)->update([
            'is_active' => true,
            'role' => 'superadmin',
        ]);
        $this->withCookie('silacek_remember', json_encode([
            'role' => 'admin',
            'id' => $adminId,
            'password_fingerprint' => hash('sha256', $passwordHash),
        ], JSON_THROW_ON_ERROR))
            ->withSession($session)
            ->get(route('admin.submissions.index'))
            ->assertRedirect(route('login'));
    }

    public function test_developer_command_creates_a_hashed_superadmin_without_promoting_existing_accounts(): void
    {
        $this->artisan('superadmin:create')
            ->expectsQuestion('Nama Superadmin', 'Developer SILACEK')
            ->expectsQuestion('Username Superadmin', 'developer-root')
            ->expectsQuestion('Email Superadmin (opsional)', 'root@example.test')
            ->expectsQuestion('Password Superadmin (minimal 12 karakter)', 'Secure-root-password-12')
            ->expectsQuestion('Ulangi password Superadmin', 'Secure-root-password-12')
            ->expectsOutput('Akun Superadmin berhasil dibuat.')
            ->assertExitCode(Command::SUCCESS);

        $superadmin = DB::table('admin')->where('username', 'developer-root')->first();
        $this->assertNotNull($superadmin);
        $this->assertSame('superadmin', $superadmin->role);
        $this->assertTrue((bool) $superadmin->is_active);
        $this->assertNotSame('Secure-root-password-12', $superadmin->password);
        $this->assertTrue(Hash::check('Secure-root-password-12', $superadmin->password));

        $this->artisan('superadmin:create')
            ->expectsQuestion('Nama Superadmin', 'Nama Tidak Dipakai')
            ->expectsQuestion('Username Superadmin', 'developer-root')
            ->expectsOutput('Username sudah digunakan. Tidak ada akun yang diubah.')
            ->assertExitCode(Command::FAILURE);

        $this->assertSame(1, DB::table('admin')->where('username', 'developer-root')->count());
    }

    public function test_staff_registration_creates_an_account_waiting_for_admin_approval(): void
    {
        $this->post(route('registration.store'), [
            'nama_lengkap' => 'Staff Baru',
            'nip' => '198001012020011008',
            'email' => 'staff.baru@example.test',
            'no_hp' => '6281234567890',
            'password' => 'staff-password-123',
            'password_confirmation' => 'staff-password-123',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Pendaftaran berhasil dikirim. Silakan tunggu persetujuan.');

        $staff = DB::table('registrasi')->where('nip', '198001012020011008')->first();

        $this->assertNotNull($staff);
        $this->assertSame('menunggu', $staff->status);
        $this->assertTrue(Hash::check('staff-password-123', $staff->password));
    }

    public function test_approved_employee_account_is_checked_before_portal(): void
    {
        DB::table('registrasi')->insert([
            'nama_lengkap' => 'Pegawai',
            'nip' => 'NIP-01',
            'email' => 'pegawai@example.test',
            'no_hp' => '6281234567890',
            'password' => Hash::make('pegawai-password'),
            'status' => 'disetujui',
        ]);
        Http::preventStrayRequests();

        $this->post(route('login.store'), [
            'identifier' => 'NIP-01',
            'password' => 'pegawai-password',
        ])
            ->assertRedirect(route('applicant-profile.complete'))
            ->assertSessionHas('actor_role', 'staff')
            ->assertSessionHas('actor_id', 1);

        Http::assertNothingSent();
    }

    public function test_pending_employee_account_cannot_log_in_or_access_staff_pages(): void
    {
        DB::table('registrasi')->insert([
            'nama_lengkap' => 'Pegawai Menunggu',
            'nip' => '198001012020011009',
            'email' => 'pegawai.menunggu@example.test',
            'no_hp' => '6281234567890',
            'password' => Hash::make('pegawai-password'),
            'status' => 'menunggu',
        ]);
        Http::preventStrayRequests();

        $this->post(route('login.store'), [
            'identifier' => '198001012020011009',
            'password' => 'pegawai-password',
        ])
            ->assertSessionHasErrors('login')
            ->assertSessionHas('errors', function ($errors): bool {
                return str_contains($errors->first('login'), 'menunggu persetujuan');
            })
            ->assertSessionMissing('actor_role');

        $this->withSession([
            'actor_role' => 'staff',
            'actor_id' => 1,
            'actor_name' => 'Pegawai Menunggu',
        ])->get(route('dashboard'))
            ->assertRedirect(route('login'));

        Http::assertNothingSent();
    }

    public function test_matching_employee_nip_can_fall_through_to_portal_when_its_password_does_not_match(): void
    {
        DB::table('registrasi')->insert([
            'nama_lengkap' => 'Pegawai',
            'nip' => '12345',
            'email' => 'pegawai@example.test',
            'no_hp' => '6281234567890',
            'password' => Hash::make('pegawai-password'),
            'status' => 'disetujui',
        ]);
        $this->fakePortalLoginAndProfile();

        $this->post(route('login.store'), [
            'identifier' => '12345',
            'password' => 'portal-password',
            'remember' => '1',
        ])
            ->assertRedirect(route('applicant-profile.complete'))
            ->assertSessionHas('actor_role', 'mahasiswa')
            ->assertSessionHas('actor_name', 'Mahasiswa Contoh')
            ->assertSessionHas('actor_nim_nip', '12345')
            ->assertSessionHas('actor_jurusan', 'Sistem Informasi')
            ->assertSessionHas('portal_token', 'test-portal-token')
            ->assertSessionMissing('password');

        $this->assertSame(1, DB::table('registrasi')->count());
    }

    public function test_portal_login_rejects_profiles_with_unconfigured_fields(): void
    {
        Config::set('services.siakad.profile_fields', [
            'name' => null,
            'identity' => null,
            'department' => null,
            'role' => null,
        ]);
        $this->fakePortalLoginAndProfile();

        $this->post(route('login.store'), [
            'identifier' => '12345',
            'password' => 'portal-password',
        ])
            ->assertSessionHasErrors('login')
            ->assertSessionHas('errors', function ($errors): bool {
                return str_contains($errors->first('login'), 'pemetaan data profil belum dikonfigurasi');
            })
            ->assertSessionMissing('portal_token')
            ->assertSessionMissing('password');

        Http::assertSent(fn ($request): bool => $request->url() === 'https://portal.example.test/api/v2/logout');
    }

    public function test_student_profile_can_be_identified_by_its_configured_profile_marker(): void
    {
        Config::set('services.siakad.profile_fields.identity', 'data.nim');
        Config::set('services.siakad.profile_fields.role', null);
        Config::set('services.siakad.profile_roles', [
            'mahasiswa' => null,
            'dosen' => null,
        ]);
        Config::set('services.siakad.profile_role_markers', [
            'mahasiswa' => 'data.nim',
            'dosen' => null,
        ]);
        $this->fakePortalLoginAndProfile();

        $this->post(route('login.store'), [
            'identifier' => '12345',
            'password' => 'portal-password',
        ])
            ->assertRedirect(route('applicant-profile.complete'))
            ->assertSessionHas('actor_role', 'mahasiswa')
            ->assertSessionHas('actor_nim_nip', '12345');
    }

    public function test_portal_students_and_lecturers_can_view_read_only_profiles(): void
    {
        Storage::fake('local');
        foreach (['mahasiswa' => 'Mahasiswa', 'dosen' => 'Dosen'] as $role => $label) {
            $identity = $role === 'dosen' ? '19800101' : '12345678';
            $this->createCompleteApplicantProfile($role, $identity);
            $response = $this->withSession([
                'actor_role' => $role,
                'actor_name' => 'Pengguna Portal',
                'actor_nim_nip' => $identity,
                'actor_jurusan' => 'Program Contoh',
                'portal_token' => 'test-portal-token',
            ])->get(route('profile.edit'));

            $response
                ->assertOk()
                ->assertSee('Profil Saya')
                ->assertSee($role === 'dosen' ? 'Dosen Contoh' : 'Pengguna Portal')
                ->assertSee($identity)
                ->assertSee($label)
                ->assertDontSee('Simpan Perubahan');

            if ($role === 'dosen') {
                $response->assertSee('Institusi')
                    ->assertSee(\App\Services\ApplicantProfileService::DOSEN_INSTITUTION)
                    ->assertSee('Jenis Pengaju')
                    ->assertDontSee('Program Studi / Unit');
            } else {
                $response->assertSee('Program Studi / Unit')
                    ->assertSee('Program Contoh')
                    ->assertSee('Jenis Pengguna');
            }
        }
    }

    public function test_dosen_login_displays_the_saved_unit_and_role_as_read_only_profile_data(): void
    {
        Storage::fake('local');
        $identity = '19800101';
        $this->createCompleteApplicantProfile('dosen', $identity);
        Http::fake([
            'portal.example.test/api/v2/portal/login' => Http::response([
                'data' => [
                    'username' => $identity,
                    'nama' => 'Nama dari Portal',
                    'role' => 'dosen',
                    'token' => 'test-portal-token',
                ],
            ]),
        ]);

        $this->post(route('login.store'), [
            'identifier' => 'portal-login-username',
            'password' => 'portal-password',
        ])->assertRedirect(route('dashboard'))
            ->assertSessionHas('actor_role', 'dosen')
            ->assertSessionHas('actor_name', 'Dosen Contoh')
            ->assertSessionHas('actor_nim_nip', $identity)
            ->assertSessionHas('actor_jurusan', \App\Services\ApplicantProfileService::DOSEN_INSTITUTION);

        $this->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Dosen Contoh')
            ->assertSee($identity)
            ->assertSee(\App\Services\ApplicantProfileService::DOSEN_INSTITUTION)
            ->assertSee('Institusi')
            ->assertSee('Jenis Pengaju')
            ->assertSee('value="Dosen" readonly', false)
            ->assertDontSee('Program Studi / Unit')
            ->assertDontSee('name="jenis_pengaju"', false)
            ->assertDontSee('Simpan Perubahan');

        Http::assertNotSent(fn ($request): bool => $request->url() === 'https://portal.example.test/api/v2/profil');
    }

    public function test_dosen_can_edit_profile_on_the_profile_page_and_returns_to_read_only_view_after_saving(): void
    {
        Storage::fake('local');
        $identity = '19800101';
        $this->createCompleteApplicantProfile('dosen', $identity);
        $session = [
            'actor_role' => 'dosen',
            'actor_name' => 'Dosen Contoh',
            'actor_nim_nip' => $identity,
            'actor_jurusan' => \App\Services\ApplicantProfileService::DOSEN_INSTITUTION,
            'portal_token' => 'test-portal-token',
        ];

        $this->withSession($session)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Perbarui Data Profil atau Bukti')
            ->assertDontSee('name="nama_lengkap"', false);

        $this->withSession($session)->get(route('profile.edit', ['edit' => 1]))
            ->assertOk()
            ->assertSee('name="nama_lengkap"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="no_hp"', false)
            ->assertSee('name="ss_ig_perpus"', false)
            ->assertSee('name="ss_ig_cinta_pustaka"', false)
            ->assertSee('name="ss_tiktok_cinta_pustaka"', false);

        $this->withSession($session)->post(route('applicant-profile.complete.store'), [
            'return_to_profile' => '1',
            'nama_lengkap' => 'Nama Dosen Diperbarui',
            'email' => 'dosen.updated@example.test',
            'no_hp' => '081234567890',
        ])->assertRedirect(route('profile.edit'))
            ->assertSessionHas('profile_updated');

        $this->withSession($session)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('value="Nama Dosen Diperbarui" readonly', false)
            ->assertSee('value="dosen.updated@example.test" readonly', false)
            ->assertDontSee('name="nama_lengkap"', false)
            ->assertDontSee('type="file"', false);

        $this->assertDatabaseHas('applicant_profiles', [
            'actor_role' => 'dosen',
            'actor_identity' => $identity,
            'nama_lengkap' => 'Nama Dosen Diperbarui',
            'email' => 'dosen.updated@example.test',
            'no_hp' => '081234567890',
            'jurusan' => \App\Services\ApplicantProfileService::DOSEN_INSTITUTION,
        ]);
    }

    public function test_dosen_can_complete_profile_with_a_self_entered_name_and_fixed_institution(): void
    {
        Storage::fake('local');
        $identity = '19800101';
        $proofPaths = [];
        foreach (['ss_ig_perpus', 'ss_ig_cinta_pustaka', 'ss_tiktok_cinta_pustaka'] as $field) {
            $proofPaths[$field] = "profile-proofs/dosen/{$identity}/{$field}.png";
            Storage::disk('local')->put($proofPaths[$field], 'existing proof');
        }
        DB::table('applicant_profiles')->insert([
            'actor_role' => 'dosen',
            'actor_identity' => $identity,
            'nama_lengkap' => null,
            'email' => 'dosen-lama@example.test',
            'no_hp' => '081111111111',
            'jurusan' => 'Unit Lama',
            ...$proofPaths,
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Http::fake([
            'portal.example.test/api/v2/portal/login' => Http::response([
                'data' => [
                    'username' => $identity,
                    'nama' => 'Nama dari Portal',
                    'role' => 'dosen',
                    'token' => 'test-portal-token',
                ],
            ]),
        ]);
        $this->post(route('login.store'), [
            'identifier' => 'portal-login-username',
            'password' => 'portal-password',
        ])->assertRedirect(route('applicant-profile.complete'))
            ->assertSessionHas('actor_role', 'dosen')
            ->assertSessionHas('actor_name', 'Dosen')
            ->assertSessionHas('actor_nim_nip', $identity)
            ->assertSessionHas('actor_jurusan', \App\Services\ApplicantProfileService::DOSEN_INSTITUTION);
        Http::assertNotSent(fn ($request): bool => $request->url() === 'https://portal.example.test/api/v2/profil');

        $this->get(route('applicant-profile.complete'))
            ->assertOk()
            ->assertSee('name="nama_lengkap"', false)
            ->assertSee('value="'.$identity.'" readonly', false)
            ->assertSee('Simpan Profil', false)
            ->assertSee('Institusi')
            ->assertSee(\App\Services\ApplicantProfileService::DOSEN_INSTITUTION);

        $this->post(route('applicant-profile.complete.store'), [
            'nama_lengkap' => 'Nama Pilihan Dosen',
            'email' => 'dosen@example.test',
            'no_hp' => '081234567890',
            'jurusan' => 'Institusi yang diubah',
        ])->assertRedirect(route('dashboard'))
            ->assertSessionHas('actor_role', 'dosen')
            ->assertSessionHas('actor_name', 'Nama Pilihan Dosen');

        $this->assertSame(1, DB::table('applicant_profiles')->where('actor_role', 'dosen')->count());
        $this->assertDatabaseHas('applicant_profiles', [
            'actor_role' => 'dosen',
            'actor_identity' => $identity,
            'nama_lengkap' => 'Nama Pilihan Dosen',
            'email' => 'dosen@example.test',
            'no_hp' => '081234567890',
            'jurusan' => \App\Services\ApplicantProfileService::DOSEN_INSTITUTION,
        ]);
        foreach ($proofPaths as $path) {
            Storage::disk('local')->assertExists($path);
        }
    }

    public function test_approved_employee_can_complete_profile_without_changing_employee_login_data(): void
    {
        Storage::fake('local');
        $staffId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Pegawai Contoh',
            'nip' => '199001012020011001',
            'email' => 'pegawai@example.test',
            'no_hp' => '6281234567890',
            'password' => Hash::make('staff-password'),
            'status' => 'disetujui',
        ]);

        $this->withSession([
            'actor_role' => 'staff',
            'actor_id' => $staffId,
            'actor_name' => 'Pegawai Contoh',
        ])->get(route('applicant-profile.complete'))
            ->assertOk()
            ->assertSee('<label for="actor_identity">NIP</label>', false);

        $this->withSession([
            'actor_role' => 'staff',
            'actor_id' => $staffId,
            'actor_name' => 'Pegawai Contoh',
        ])->post(route('applicant-profile.complete.store'), [
            'email' => 'pegawai.profil@example.test',
            'no_hp' => '081234567890',
            'jurusan' => 'Unit Perpustakaan',
            'ss_ig_perpus' => $this->fakePng('staff-library.png'),
            'ss_ig_cinta_pustaka' => $this->fakePng('staff-cinta.png'),
            'ss_tiktok_cinta_pustaka' => $this->fakePng('staff-tiktok.png'),
        ])->assertRedirect(route('dashboard'))
            ->assertSessionHas('actor_role', 'staff');

        $this->assertDatabaseHas('applicant_profiles', [
            'actor_role' => 'staff',
            'actor_identity' => '199001012020011001',
            'email' => 'pegawai.profil@example.test',
            'no_hp' => '081234567890',
            'jurusan' => 'Unit Perpustakaan',
        ]);
        $this->assertDatabaseHas('registrasi', [
            'id_registrasi' => $staffId,
            'email' => 'pegawai@example.test',
            'no_hp' => '6281234567890',
            'status' => 'disetujui',
        ]);
    }

    public function test_staff_profile_shows_unit_and_saves_it_without_changing_nip_or_submitter_type(): void
    {
        Storage::fake('local');
        $staffId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Pegawai Contoh',
            'nip' => '199001012020011001',
            'email' => 'pegawai@example.test',
            'no_hp' => '6281234567890',
            'password' => Hash::make('staff-password'),
            'status' => 'disetujui',
        ]);
        $this->createCompleteApplicantProfile('staff', '199001012020011001');
        $this->post(route('login.store'), [
            'identifier' => '199001012020011001',
            'password' => 'staff-password',
        ])->assertRedirect(route('dashboard'))
            ->assertSessionHas('actor_role', 'staff')
            ->assertSessionHas('actor_id', $staffId);

        $this->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Pegawai Contoh')
            ->assertSee('199001012020011001')
            ->assertSee('Email')
            ->assertSee('Nomor Handphone (WhatsApp)')
            ->assertSee('Unit')
            ->assertSee('Program Contoh')
            ->assertSee('Jenis Pengaju')
            ->assertSee('value="Pegawai" readonly', false)
            ->assertSee('value="199001012020011001" readonly', false)
            ->assertSee('Simpan Perubahan');

        $this->put(route('profile.update'), [
            'nama_lengkap' => 'Pegawai Contoh',
            'nip' => '100',
            'email' => 'pegawai@example.test',
            'no_hp' => '6281234567890',
            'jurusan' => 'Unit Perpustakaan',
            'jenis_pengaju' => 'dosen',
        ])->assertRedirect(route('profile.edit'));

        $this->assertDatabaseHas('registrasi', [
            'id_registrasi' => $staffId,
            'nip' => '199001012020011001',
        ]);
        $this->assertDatabaseHas('applicant_profiles', [
            'actor_role' => 'staff',
            'actor_identity' => '199001012020011001',
            'jurusan' => 'Unit Perpustakaan',
        ]);

        $this->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('value="Unit Perpustakaan"', false)
            ->assertSee('value="Pegawai" readonly', false);
    }

    public function test_new_portal_applicant_must_complete_profile_before_dashboard_access(): void
    {
        $session = [
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'actor_jurusan' => 'Program Contoh',
            'portal_token' => 'test-portal-token',
        ];

        $this->withSession($session)
            ->get(route('dashboard'))
            ->assertRedirect(route('applicant-profile.complete'));

        $this->withSession($session)
            ->get(route('pengajuan.create'))
            ->assertRedirect(route('applicant-profile.complete'));

        $this->withSession($session)
            ->get(route('applicant-profile.complete'))
            ->assertOk()
            ->assertSee('Lengkapi Profil')
            ->assertSee('<label for="actor_identity">NIM</label>', false)
            ->assertSee('perpustakaansyekhnurjaticirebon', false)
            ->assertSee('cintapustaka.snj_', false);
    }

    public function test_profile_completion_saves_contact_data_and_follow_screenshots(): void
    {
        Storage::fake('local');

        $this->withSession([
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'actor_jurusan' => 'Program Contoh',
            'portal_token' => 'test-portal-token',
        ])->post(route('applicant-profile.complete.store'), [
            'email' => 'mahasiswa@example.test',
            'no_hp' => '081234567890',
            'jurusan' => 'Sistem Informasi',
            'ss_ig_perpus' => $this->fakePng('instagram-library.png'),
            'ss_ig_cinta_pustaka' => $this->fakePng('instagram-cinta.png'),
            'ss_tiktok_cinta_pustaka' => $this->fakePng('tiktok-cinta.png'),
        ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('applicant_profiles', [
            'actor_role' => 'mahasiswa',
            'actor_identity' => '20260101',
            'email' => 'mahasiswa@example.test',
            'no_hp' => '081234567890',
            'jurusan' => 'Sistem Informasi',
        ]);

        $profile = DB::table('applicant_profiles')
            ->where('actor_role', 'mahasiswa')
            ->where('actor_identity', '20260101')
            ->first();
        foreach (['ss_ig_perpus', 'ss_ig_cinta_pustaka', 'ss_tiktok_cinta_pustaka'] as $field) {
            Storage::disk('local')->assertExists($profile->{$field});
        }
    }

    public function test_portal_user_cannot_update_profile_using_employee_profile_endpoint(): void
    {
        Storage::fake('local');
        $this->createCompleteApplicantProfile('mahasiswa', '12345678');

        $this->withSession([
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Pengguna Portal',
            'actor_nim_nip' => '12345678',
            'portal_token' => 'test-portal-token',
        ])->put(route('profile.update'), [
            'nama_lengkap' => 'Nama Diubah',
            'email' => 'user@example.test',
            'no_hp' => '6281234567890',
        ])->assertForbidden();
    }

    public function test_portal_logout_failure_still_clears_the_local_session(): void
    {
        Http::fake(fn () => throw new ConnectionException('private connection detail'));

        $this->withSession([
            'actor_role' => 'dosen',
            'actor_name' => 'Dosen Contoh',
            'actor_nim_nip' => '19800101',
            'actor_jurusan' => 'Fakultas Contoh',
            'portal_token' => 'private-portal-token',
        ])->post(route('logout'))
            ->assertRedirect(route('login'))
            ->assertSessionMissing('portal_token')
            ->assertSessionMissing('actor_role');

        Http::assertSent(fn ($request): bool => $request->url() === 'https://portal.example.test/api/v2/logout'
            && $request->hasHeader('Authorization', 'Bearer private-portal-token'));
    }

    private function fakePortalLoginAndProfile(): void
    {
        Http::fake([
            'portal.example.test/api/v2/portal/login' => Http::response([
                'data' => [
                    'username' => '12345',
                    'nama' => 'Mahasiswa Contoh',
                    'role' => 'mahasiswa',
                    'token' => 'test-portal-token',
                ],
            ]),
            'portal.example.test/api/v2/profil' => Http::response([
                'data' => [
                    'nama' => 'Mahasiswa Contoh',
                    'nomor_induk' => '12345',
                    'nim' => '12345',
                    'program' => 'Sistem Informasi',
                    'jenis' => 'M',
                ],
            ]),
            'portal.example.test/api/v2/logout' => Http::response(['message' => 'ok']),
        ]);
    }

    private function createCompleteApplicantProfile(string $role, string $identity): void
    {
        foreach (['ss_ig_perpus', 'ss_ig_cinta_pustaka', 'ss_tiktok_cinta_pustaka'] as $field) {
            Storage::disk('local')->put("profile-proofs/{$role}/{$identity}/{$field}.png", 'proof');
        }

        DB::table('applicant_profiles')->insert([
            'actor_role' => $role,
            'actor_identity' => $identity,
            'nama_lengkap' => $role === 'dosen' ? 'Dosen Contoh' : null,
            'email' => 'user@example.test',
            'no_hp' => '081234567890',
            'jurusan' => $role === 'dosen'
                ? \App\Services\ApplicantProfileService::DOSEN_INSTITUTION
                : 'Program Contoh',
            'ss_ig_perpus' => "profile-proofs/{$role}/{$identity}/ss_ig_perpus.png",
            'ss_ig_cinta_pustaka' => "profile-proofs/{$role}/{$identity}/ss_ig_cinta_pustaka.png",
            'ss_tiktok_cinta_pustaka' => "profile-proofs/{$role}/{$identity}/ss_tiktok_cinta_pustaka.png",
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function fakePng(string $name): UploadedFile
    {
        $content = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j3ioAAAAASUVORK5CYII=',
            true
        );

        if ($content === false) {
            throw new \LogicException('File PNG test tidak dapat dibuat.');
        }

        return UploadedFile::fake()->createWithContent($name, $content);
    }
}
