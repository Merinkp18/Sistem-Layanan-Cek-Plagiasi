<?php

namespace Tests\Feature;

use App\Models\StaffAccount;
use App\Jobs\SendConfiguredEmail;
use App\Notifications\StaffPasswordResetNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('registrasi', function (Blueprint $table): void {
            $table->increments('id_registrasi');
            $table->string('nama_lengkap');
            $table->string('nip');
            $table->string('email');
            $table->string('no_hp');
            $table->string('password');
            $table->string('status');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('form_pengajuan', function (Blueprint $table): void {
            $table->increments('id_pengajuan');
            $table->string('status');
        });

        Schema::create('staff_password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('email_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('template_key', 50)->unique();
            $table->string('subject');
            $table->longText('body');
            $table->timestamps();
        });

        Schema::create('email_outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('dedupe_key')->unique();
            $table->string('template_key', 50);
            $table->string('recipient');
            $table->longText('variables');
            $table->string('status', 20)->index();
            $table->timestamp('sent_at')->nullable();
            $table->text('failure_message')->nullable();
            $table->timestamps();
        });

        Schema::create('staff_registration_rejections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('registration_id')->unique();
            $table->unsignedInteger('admin_id')->nullable();
            $table->text('reason');
            $table->timestamp('rejected_at');
            $table->timestamps();
        });

        Queue::fake([SendConfiguredEmail::class]);
    }

    public function test_admin_can_review_staff_accounts_and_approve_a_pending_account(): void
    {
        $pendingId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Menunggu',
            'nip' => '198001012020011001',
            'email' => 'staff.menunggu@example.test',
            'no_hp' => '6281234567890',
            'password' => 'hashed-password',
            'status' => 'menunggu',
        ], 'id_registrasi');
        $activeId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Aktif',
            'nip' => '198001012020011002',
            'email' => 'staff.aktif@example.test',
            'no_hp' => '6281234567891',
            'password' => 'hashed-password',
            'status' => 'disetujui',
        ]);

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('aria-label="Breadcrumb"', false)
            ->assertSee('Ruang admin')
            ->assertSee('Kelola Pengguna')
            ->assertSee('admin-nav-count">1', false)
            ->assertSeeInOrder([
                'href="'.route('dashboard').'"',
                'href="'.route('admin.submissions.index').'"',
                'href="'.route('admin.results.index').'"',
                'href="'.route('admin.reports.index').'"',
                'href="'.route('admin.users.index').'"',
                'href="'.route('admin.email.index').'"',
            ], false)
            ->assertDontSee('<span>Pengecekan</span>', false)
            ->assertDontSee('<span>Pengaturan</span>', false)
            ->assertSee('Staff Menunggu')
            ->assertSee('staff.menunggu@example.test')
            ->assertSee('Menunggu Persetujuan')
            ->assertSee(route('admin.users.approve', $pendingId), false)
            ->assertSee('href="#admin-user-approval-'.$pendingId.'"', false)
            ->assertSee('id="admin-user-approval-'.$pendingId.'"', false)
            ->assertDontSee('Staff Aktif');

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.users.approve', $pendingId))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('status', 'Akun staff Staff Menunggu berhasil disetujui dan email notifikasi dimasukkan ke antrean.');

        $this->assertSame(
            'disetujui',
            DB::table('registrasi')->where('id_registrasi', $pendingId)->value('status')
        );
        $this->assertDatabaseHas('email_outbox', [
            'dedupe_key' => 'staff-approval:'.$pendingId.':approved',
            'recipient' => 'staff.menunggu@example.test',
            'status' => 'queued',
        ]);
        Queue::assertPushed(SendConfiguredEmail::class, fn (SendConfiguredEmail $job): bool => $job->deliveryId > 0);

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('admin-nav-count">0', false);

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->get(route('admin.users.index', ['tab' => 'staff']))
            ->assertOk()
            ->assertSee('Manajemen Akun Staf')
            ->assertSee('Staff Menunggu')
            ->assertSee('staff.menunggu@example.test')
            ->assertSee('Staff Aktif')
            ->assertSee('staff.aktif@example.test')
            ->assertSee('Aktif')
            ->assertSee(route('admin.users.password-reset', $activeId), false)
            ->assertSee('admin-user-password-reset-'.$activeId)
            ->assertDontSee('hashed-password');
    }

    public function test_staff_account_list_is_newest_first_with_chronological_numbers_across_pages(): void
    {
        $createdAt = now()->subDays(12)->startOfSecond();
        foreach (range(1, 12) as $number) {
            DB::table('registrasi')->insert([
                'nama_lengkap' => "Staff {$number}",
                'nip' => str_pad((string) $number, 18, '0', STR_PAD_LEFT),
                'email' => "staff{$number}@example.test",
                'no_hp' => '6281234567890',
                'password' => 'hashed-password',
                'status' => 'disetujui',
                'created_at' => $createdAt->copy()->addDays($number === 12 ? 11 : $number),
            ]);
        }

        $session = [
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ];

        $firstPage = $this->withSession($session)->get(route('admin.users.index', ['tab' => 'staff']));
        $firstPage->assertOk()
            ->assertSeeInOrder([
                '<td>1</td>',
                '<td>2</td>',
                '<td>3</td>',
                '<td>4</td>',
                '<td>5</td>',
                '<td>6</td>',
                '<td>7</td>',
                '<td>8</td>',
                '<td>9</td>',
                '<td>10</td>',
            ], false)
            ->assertViewHas('staffAccounts', fn ($accounts): bool => $accounts->count() === 10
                && $accounts->first()->nama_lengkap === 'Staff 12'
                && $accounts->last()->nama_lengkap === 'Staff 3');

        $secondPage = $this->withSession($session)->get(route('admin.users.index', [
            'tab' => 'staff',
            'staff_page' => 2,
        ]));
        $secondPage->assertOk()
            ->assertSeeInOrder(['<td>11</td>', '<td>12</td>'], false)
            ->assertViewHas('staffAccounts', fn ($accounts): bool => $accounts->currentPage() === 2
                && $accounts->count() === 2
                && $accounts->first()->nama_lengkap === 'Staff 2'
                && $accounts->last()->nama_lengkap === 'Staff 1');
    }

    public function test_staff_account_list_remains_available_before_created_at_migration(): void
    {
        DB::table('registrasi')->insert([
            'nama_lengkap' => 'Staff Lama',
            'nip' => '123456789012345678',
            'email' => 'staff.lama@example.test',
            'no_hp' => '6281234567890',
            'password' => 'hashed-password',
            'status' => 'disetujui',
        ]);
        Schema::table('registrasi', function (Blueprint $table): void {
            $table->dropColumn('created_at');
        });

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->get(route('admin.users.index', ['tab' => 'staff']))
            ->assertOk()
            ->assertSee('Staff Lama')
            ->assertSee('<td>1</td>', false);
    }

    public function test_approval_is_kept_and_email_is_queued_for_asynchronous_delivery(): void
    {
        $registrationId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Email Gagal',
            'nip' => '198001012020011004',
            'email' => 'staff.gagal@example.test',
            'no_hp' => '6281234567890',
            'password' => 'hashed-password',
            'status' => 'menunggu',
        ], 'id_registrasi');

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.users.approve', $registrationId))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('status', 'Akun staff Staff Email Gagal berhasil disetujui dan email notifikasi dimasukkan ke antrean.');

        $this->assertSame(
            'disetujui',
            DB::table('registrasi')->where('id_registrasi', $registrationId)->value('status')
        );
        $this->assertDatabaseHas('email_outbox', [
            'dedupe_key' => 'staff-approval:'.$registrationId.':approved',
            'status' => 'queued',
        ]);
    }

    public function test_approval_message_reports_queueing_not_delivery(): void
    {
        config(['mail.default' => 'log']);

        $registrationId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Log Mailer',
            'nip' => '198001012020011005',
            'email' => 'staff.log@example.test',
            'no_hp' => '6281234567890',
            'password' => 'hashed-password',
            'status' => 'menunggu',
        ], 'id_registrasi');

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.users.approve', $registrationId))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'dimasukkan ke antrean'));

        $this->assertSame(
            'disetujui',
            DB::table('registrasi')->where('id_registrasi', $registrationId)->value('status')
        );
        $this->assertDatabaseHas('email_outbox', [
            'dedupe_key' => 'staff-approval:'.$registrationId.':approved',
            'status' => 'queued',
        ]);
    }

    public function test_admin_can_resend_login_notification_for_an_approved_account(): void
    {
        $registrationId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Kirim Ulang',
            'nip' => '198001012020011006',
            'email' => 'staff.resend@example.test',
            'no_hp' => '6281234567890',
            'password' => 'hashed-password',
            'status' => 'disetujui',
        ], 'id_registrasi');

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->get(route('admin.users.index', ['tab' => 'staff']))
            ->assertOk()
            ->assertSee('Kirim Ulang Email')
            ->assertSee(route('admin.users.notification', $registrationId), false);

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.users.notification', $registrationId))
            ->assertRedirect(route('admin.users.index', ['tab' => 'staff']))
            ->assertSessionHas('status', 'Email pemberitahuan login dimasukkan ke antrean untuk staff.resend@example.test.');

        $this->assertDatabaseHas('email_outbox', [
            'dedupe_key' => 'staff-approval:'.$registrationId.':resend:'.now()->toDateString(),
            'recipient' => 'staff.resend@example.test',
            'status' => 'queued',
        ]);
    }

    public function test_admin_can_send_reset_link_only_to_approved_staff(): void
    {
        config(['mail.default' => 'smtp']);
        Notification::fake();

        $staffId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Reset',
            'nip' => '198001012020011012',
            'email' => 'staff.reset@example.test',
            'no_hp' => '6281234567890',
            'password' => Hash::make('old-password'),
            'status' => 'disetujui',
        ], 'id_registrasi');
        $pendingId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Pending',
            'nip' => '198001012020011013',
            'email' => 'staff.pending@example.test',
            'no_hp' => '6281234567890',
            'password' => Hash::make('old-password'),
            'status' => 'menunggu',
        ], 'id_registrasi');

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.users.password-reset', $staffId))
            ->assertRedirect(route('admin.users.index', ['tab' => 'staff']))
            ->assertSessionHas('status', 'Tautan reset password berhasil dikirim ke staff.reset@example.test.');

        $staff = StaffAccount::query()->findOrFail($staffId);
        Notification::assertSentTo($staff, StaffPasswordResetNotification::class);
        $this->assertDatabaseHas('staff_password_reset_tokens', ['email' => 'staff.reset@example.test']);

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.users.password-reset', $pendingId))
            ->assertNotFound();

        $this->assertDatabaseMissing('staff_password_reset_tokens', ['email' => 'staff.pending@example.test']);
        $this->assertTrue(Hash::check(
            'old-password',
            DB::table('registrasi')->where('id_registrasi', $staffId)->value('password')
        ));
    }

    public function test_staff_password_reset_token_is_single_use_and_password_is_hashed(): void
    {
        $staffId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Token',
            'nip' => '198001012020011014',
            'email' => 'staff.token@example.test',
            'no_hp' => '6281234567890',
            'password' => Hash::make('old-password'),
            'status' => 'disetujui',
        ], 'id_registrasi');
        $staff = StaffAccount::query()->findOrFail($staffId);
        $token = Password::broker('staff')->createToken($staff);

        $this->get(route('password.reset', ['token' => $token, 'email' => $staff->email]))
            ->assertOk()
            ->assertSee('Atur Ulang Password');

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $staff->email,
            'password' => 'newsecure123',
            'password_confirmation' => 'newsecure123',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Password akun staf berhasil diubah. Silakan masuk menggunakan password baru.');

        $savedHash = DB::table('registrasi')->where('id_registrasi', $staffId)->value('password');
        $this->assertNotSame('newsecure123', $savedHash);
        $this->assertTrue(Hash::check('newsecure123', $savedHash));
        $this->assertFalse(Password::broker('staff')->tokenExists($staff, $token));

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $staff->email,
            'password' => 'anothersecure456',
            'password_confirmation' => 'anothersecure456',
        ])->assertSessionHasErrors('email');

        $this->assertSame(
            $savedHash,
            DB::table('registrasi')->where('id_registrasi', $staffId)->value('password')
        );
    }

    public function test_expired_staff_password_reset_token_is_rejected(): void
    {
        $staffId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Expired Token',
            'nip' => '198001012020011015',
            'email' => 'staff.expired@example.test',
            'no_hp' => '6281234567890',
            'password' => Hash::make('old-password'),
            'status' => 'disetujui',
        ], 'id_registrasi');
        $staff = StaffAccount::query()->findOrFail($staffId);
        $token = Password::broker('staff')->createToken($staff);
        DB::table('staff_password_reset_tokens')
            ->where('email', $staff->email)
            ->update(['created_at' => now()->subMinutes(61)]);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $staff->email,
            'password' => 'newsecure123',
            'password_confirmation' => 'newsecure123',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check(
            'old-password',
            DB::table('registrasi')->where('id_registrasi', $staffId)->value('password')
        ));
    }

    public function test_reset_email_is_reported_as_failed_for_non_sending_mailer(): void
    {
        config(['mail.default' => 'log']);
        \Illuminate\Support\Facades\Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                $this->assertSame(
                    'Tautan reset password akun staf tidak dikirim karena mailer tidak mengirim email.',
                    $message
                );
                $this->assertSame('log', $context['mailer']);

                return true;
            });
        Notification::fake();

        $staffId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Log Mailer',
            'nip' => '198001012020011016',
            'email' => 'staff.log.reset@example.test',
            'no_hp' => '6281234567890',
            'password' => Hash::make('old-password'),
            'status' => 'disetujui',
        ], 'id_registrasi');

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.users.password-reset', $staffId))
            ->assertRedirect(route('admin.users.index', ['tab' => 'staff']))
            ->assertSessionHas('approval_warning');

        $this->assertDatabaseMissing('staff_password_reset_tokens', ['email' => 'staff.log.reset@example.test']);
        Notification::assertNothingSent();
    }

    public function test_admin_can_reject_pending_staff_and_rejection_is_persisted_atomically(): void
    {
        $registrationId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Ditolak',
            'nip' => '198001012020011018',
            'email' => 'staff.ditolak@example.test',
            'no_hp' => '6281234567890',
            'password' => 'hashed-password',
            'status' => 'menunggu',
        ], 'id_registrasi');

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 12,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.users.reject', $registrationId), [
            'alasan_penolakan' => 'Dokumen persyaratan belum lengkap.',
        ])->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('status', 'Pendaftaran Staff Ditolak ditolak; email pemberitahuan dimasukkan ke antrean.');

        $this->assertDatabaseHas('registrasi', [
            'id_registrasi' => $registrationId,
            'status' => 'ditolak',
        ]);
        $this->assertDatabaseHas('staff_registration_rejections', [
            'registration_id' => $registrationId,
            'admin_id' => 12,
            'reason' => 'Dokumen persyaratan belum lengkap.',
        ]);
        $this->assertDatabaseHas('email_outbox', [
            'dedupe_key' => 'staff-rejection:'.$registrationId,
            'recipient' => 'staff.ditolak@example.test',
            'status' => 'queued',
        ]);

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 12,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.users.reject', $registrationId), [
            'alasan_penolakan' => 'Percobaan kedua.',
        ])->assertConflict();

        $this->assertDatabaseHas('staff_registration_rejections', [
            'registration_id' => $registrationId,
            'reason' => 'Dokumen persyaratan belum lengkap.',
        ]);
        $this->assertSame(1, DB::table('email_outbox')->where('dedupe_key', 'staff-rejection:'.$registrationId)->count());
    }

    public function test_rejection_reason_cannot_be_only_whitespace(): void
    {
        $registrationId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Tanpa Alasan',
            'nip' => '198001012020011019',
            'email' => 'staff.tanpa.alasan@example.test',
            'no_hp' => '6281234567890',
            'password' => 'hashed-password',
            'status' => 'menunggu',
        ], 'id_registrasi');

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 12,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.users.reject', $registrationId), [
            'alasan_penolakan' => '   ',
        ])->assertSessionHasErrors('alasan_penolakan');

        $this->assertSame('menunggu', DB::table('registrasi')->where('id_registrasi', $registrationId)->value('status'));
        $this->assertDatabaseMissing('staff_registration_rejections', ['registration_id' => $registrationId]);
        $this->assertDatabaseMissing('email_outbox', ['dedupe_key' => 'staff-rejection:'.$registrationId]);
    }

    public function test_approval_route_is_not_available_to_non_admins(): void
    {
        $registrationId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Menunggu',
            'nip' => '198001012020011003',
            'email' => 'staff@example.test',
            'no_hp' => '6281234567890',
            'password' => 'hashed-password',
            'status' => 'menunggu',
        ], 'id_registrasi');

        $this->withSession(['actor_role' => 'mahasiswa'])
            ->post(route('admin.users.approve', $registrationId))
            ->assertRedirect(route('login'));

        $this->assertSame(
            'menunggu',
            DB::table('registrasi')->where('id_registrasi', $registrationId)->value('status')
        );
    }

    public function test_password_reset_admin_route_is_not_available_to_non_admins(): void
    {
        $registrationId = DB::table('registrasi')->insertGetId([
            'nama_lengkap' => 'Staff Proteksi Reset',
            'nip' => '198001012020011017',
            'email' => 'staff.proteksi.reset@example.test',
            'no_hp' => '6281234567890',
            'password' => Hash::make('old-password'),
            'status' => 'disetujui',
        ], 'id_registrasi');

        $this->withSession(['actor_role' => 'mahasiswa'])
            ->post(route('admin.users.password-reset', $registrationId))
            ->assertRedirect(route('login'));

        $this->assertDatabaseMissing('staff_password_reset_tokens', [
            'email' => 'staff.proteksi.reset@example.test',
        ]);
    }
}
