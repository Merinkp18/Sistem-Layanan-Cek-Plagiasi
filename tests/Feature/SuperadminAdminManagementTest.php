<?php

namespace Tests\Feature;

use App\Models\AdminAccount;
use App\Notifications\AdminPasswordResetNotification;
use App\Services\AdminAccountVersion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SuperadminAdminManagementTest extends TestCase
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
            $table->string('email', 100)->nullable()->unique();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('admin_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('admin_id')->nullable()->index();
            $table->string('admin_name', 150);
            $table->string('actor_role', 20);
            $table->string('action', 80)->index();
            $table->unsignedInteger('submission_id')->nullable()->index();
            $table->string('before_status', 20)->nullable();
            $table->string('after_status', 20)->nullable();
            $table->text('before_result_file')->nullable();
            $table->text('after_result_file')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('admin_password_reset_tokens', function (Blueprint $table): void {
            $table->string('email', 100)->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        config(['auth.passwords.admin_accounts.table' => 'admin_password_reset_tokens']);
    }

    public function test_superadmin_can_create_and_edit_an_admin_and_changes_are_audited(): void
    {
        $superadminId = $this->createAccount('Superadmin', 'root', 'superadmin');
        $this->asSuperadmin($superadminId);

        $this->post(route('superadmin.admins.store'), [
            'nama' => 'Admin Baru',
            'username' => 'admin.baru',
            'email' => '  ADMIN.BARU@EXAMPLE.TEST ',
            'password' => 'secure-admin-password-12',
            'password_confirmation' => 'secure-admin-password-12',
        ])->assertRedirect(route('superadmin.admins.index'))
            ->assertSessionHas('status');

        $admin = DB::table('admin')->where('username', 'admin.baru')->first();
        $this->assertNotNull($admin);
        $this->assertSame('admin', $admin->role);
        $this->assertSame('admin.baru@example.test', $admin->email);
        $this->assertTrue((bool) $admin->is_active);
        $this->assertTrue(Hash::check('secure-admin-password-12', $admin->password));

        $this->assertAudit('superadmin.admin.created', $superadminId, $admin->id_admin);
        $createdMetadata = json_decode(
            DB::table('admin_activity_logs')->where('action', 'superadmin.admin.created')->value('metadata'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $this->assertArrayNotHasKey('password', $createdMetadata);
        $this->assertStringNotContainsString('secure-admin-password-12', json_encode($createdMetadata));

        $version = app(AdminAccountVersion::class)->for($admin);
        $this->put(route('superadmin.admins.update', $admin->id_admin), [
            'target_admin_id' => $admin->id_admin,
            'version' => $version,
            'nama' => 'Admin Diperbarui',
            'username' => 'admin.updated',
            'email' => 'admin.updated@example.test',
        ])->assertRedirect(route('superadmin.admins.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('admin', [
            'id_admin' => $admin->id_admin,
            'nama' => 'Admin Diperbarui',
            'username' => 'admin.updated',
            'email' => 'admin.updated@example.test',
            'role' => 'admin',
        ]);
        $this->assertAudit('superadmin.admin.updated', $superadminId, $admin->id_admin);
    }

    public function test_superadmin_can_activate_and_deactivate_admin_and_inactive_session_is_rejected(): void
    {
        $superadminId = $this->createAccount('Superadmin', 'root', 'superadmin');
        $adminId = $this->createAccount('Admin Target', 'admin-target', 'admin');
        DB::table('admin')->where('id_admin', $adminId)->update(['is_active' => false]);
        $this->asSuperadmin($superadminId);

        $inactive = DB::table('admin')->where('id_admin', $adminId)->first();
        $this->patch(route('superadmin.admins.status', $adminId), [
            'version' => app(AdminAccountVersion::class)->for($inactive),
        ])->assertRedirect(route('superadmin.admins.index'));
        $this->assertDatabaseHas('admin', ['id_admin' => $adminId, 'is_active' => true]);
        $this->assertAudit('superadmin.admin.activated', $superadminId, $adminId);

        $active = DB::table('admin')->where('id_admin', $adminId)->first();
        $this->patch(route('superadmin.admins.status', $adminId), [
            'version' => app(AdminAccountVersion::class)->for($active),
        ])->assertRedirect(route('superadmin.admins.index'));
        $this->assertDatabaseHas('admin', ['id_admin' => $adminId, 'is_active' => false]);
        $this->assertAudit('superadmin.admin.deactivated', $superadminId, $adminId);

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => $adminId,
            'actor_name' => 'Admin Target',
        ])->get(route('admin.submissions.index'))
            ->assertRedirect(route('login'));
    }

    public function test_superadmin_can_send_and_complete_an_admin_password_reset(): void
    {
        config(['mail.default' => 'smtp']);
        Notification::fake();
        $superadminId = $this->createAccount('Superadmin', 'root', 'superadmin');
        $adminId = $this->createAccount('Admin Reset', 'admin-reset', 'admin', 'admin.reset@example.test');
        $this->asSuperadmin($superadminId);

        $admin = DB::table('admin')->where('id_admin', $adminId)->first();
        $this->post(route('superadmin.admins.password-reset', $adminId), [
            'version' => app(AdminAccountVersion::class)->for($admin),
        ])->assertRedirect()
            ->assertSessionHas('status');

        $account = AdminAccount::query()->findOrFail($adminId);
        $token = null;
        Notification::assertSentTo(
            $account,
            AdminPasswordResetNotification::class,
            function (AdminPasswordResetNotification $notification) use (&$token): bool {
                $token = $notification->token;

                return true;
            }
        );
        $this->assertIsString($token);
        $this->assertAudit('superadmin.admin.password_reset_requested', $superadminId, $adminId);

        $this->post(route('admin.password.update'), [
            'token' => $token,
            'email' => 'admin.reset@example.test',
            'password' => 'new-admin-password-2026',
            'password_confirmation' => 'new-admin-password-2026',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $updated = DB::table('admin')->where('id_admin', $adminId)->first();
        $this->assertTrue(Hash::check('new-admin-password-2026', $updated->password));
        $this->assertAudit('admin.password_reset.completed', $adminId, $adminId);
        $this->assertDatabaseMissing('admin_password_reset_tokens', ['email' => 'admin.reset@example.test']);
    }

    public function test_superadmin_can_reset_admin_password_directly_without_an_email_address(): void
    {
        $superadminId = $this->createAccount('Superadmin', 'root', 'superadmin');
        $adminId = $this->createAccount('Admin Tanpa Email', 'admin-no-email', 'admin');
        $this->asSuperadmin($superadminId);

        $admin = DB::table('admin')->where('id_admin', $adminId)->first();
        $this->get(route('superadmin.admins.index'))
            ->assertOk()
            ->assertSee('href="#reset-admin-'.$adminId.'"', false)
            ->assertSee('action="'.route('superadmin.admins.password.update', $adminId).'"', false)
            ->assertSee('Reset password dapat dilakukan langsung di atas.');

        $this->post(route('superadmin.admins.password.update', $adminId), [
            'target_admin_id' => $adminId,
            'version' => app(AdminAccountVersion::class)->for($admin),
            'password' => 'direct-reset-admin-password',
            'password_confirmation' => 'direct-reset-admin-password',
        ])->assertRedirect(route('superadmin.admins.index'))
            ->assertSessionHas('status', 'Password Admin berhasil diatur ulang.');

        $updated = DB::table('admin')->where('id_admin', $adminId)->first();
        $this->assertTrue(Hash::check('direct-reset-admin-password', $updated->password));
        $this->assertFalse(Hash::check('existing-password', $updated->password));
        $this->assertAudit('superadmin.admin.password_reset', $superadminId, $adminId);

        $metadata = json_decode(
            DB::table('admin_activity_logs')->where('action', 'superadmin.admin.password_reset')->value('metadata'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $this->assertSame('superadmin_direct', $metadata['method']);
        $this->assertArrayNotHasKey('password', $metadata);
        $this->assertStringNotContainsString('direct-reset-admin-password', json_encode($metadata));
    }

    public function test_admin_roles_cannot_access_superadmin_management_and_superadmins_cannot_access_operations(): void
    {
        $superadminId = $this->createAccount('Superadmin', 'root', 'superadmin');
        $adminId = $this->createAccount('Admin', 'admin', 'admin');

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => $adminId,
            'actor_name' => 'Admin',
        ])->get(route('superadmin.admins.index'))->assertForbidden();

        $this->asSuperadmin($superadminId)
            ->get(route('admin.submissions.index'))
            ->assertForbidden();

        $superadmin = DB::table('admin')->where('id_admin', $superadminId)->first();
        $this->withSession([
            'actor_role' => 'superadmin',
            'actor_id' => $superadminId,
            'actor_name' => 'Superadmin',
        ])->put(route('superadmin.admins.update', $superadminId), [
            'target_admin_id' => $superadminId,
            'version' => app(AdminAccountVersion::class)->for($superadmin),
            'nama' => 'Nama Terlarang',
            'username' => 'root-updated',
            'email' => null,
        ])->assertNotFound();

        $this->assertDatabaseHas('admin', [
            'id_admin' => $superadminId,
            'role' => 'superadmin',
            'nama' => 'Superadmin',
            'username' => 'root',
        ]);
    }

    public function test_stale_admin_form_returns_conflict_without_overwriting_latest_data(): void
    {
        $superadminId = $this->createAccount('Superadmin', 'root', 'superadmin');
        $adminId = $this->createAccount('Admin Lama', 'admin-old', 'admin');
        $this->asSuperadmin($superadminId);

        $before = DB::table('admin')->where('id_admin', $adminId)->first();
        $staleVersion = app(AdminAccountVersion::class)->for($before);
        $this->patch(route('superadmin.admins.status', $adminId), [
            'version' => $staleVersion,
        ])->assertRedirect(route('superadmin.admins.index'));
        $latest = DB::table('admin')->where('id_admin', $adminId)->first();
        $this->patch(route('superadmin.admins.status', $adminId), [
            'version' => app(AdminAccountVersion::class)->for($latest),
        ])->assertRedirect(route('superadmin.admins.index'));

        $this->put(route('superadmin.admins.update', $adminId), [
            'target_admin_id' => $adminId,
            'version' => $staleVersion,
            'nama' => 'Perubahan Lama',
            'username' => 'admin-old',
            'email' => null,
        ])->assertConflict()
            ->assertSee('Data Admin sudah berubah');

        $this->assertDatabaseHas('admin', [
            'id_admin' => $adminId,
            'nama' => 'Admin Lama',
            'username' => 'admin-old',
            'is_active' => true,
        ]);
        $this->assertDatabaseMissing('admin_activity_logs', [
            'action' => 'superadmin.admin.updated',
        ]);
    }

    public function test_duplicate_admin_username_and_email_are_rejected(): void
    {
        $superadminId = $this->createAccount('Superadmin', 'root', 'superadmin');
        $this->createAccount('Existing Admin', 'existing-admin', 'admin', 'existing@example.test');
        $this->asSuperadmin($superadminId)
            ->post(route('superadmin.admins.store'), [
                'nama' => 'Duplicate Admin',
                'username' => 'existing-admin',
                'email' => 'existing@example.test',
                'password' => 'secure-admin-password-12',
                'password_confirmation' => 'secure-admin-password-12',
            ])
            ->assertSessionHasErrors(['username', 'email']);

        $this->assertSame(2, DB::table('admin')->count());
        $this->assertSame(0, DB::table('admin_activity_logs')->count());
    }

    public function test_management_list_only_contains_admin_role_accounts(): void
    {
        $superadminId = $this->createAccount('Superadmin', 'root', 'superadmin');
        $adminId = $this->createAccount('Admin Operasional', 'admin-ops', 'admin');

        $this->asSuperadmin($superadminId)
            ->get(route('superadmin.admins.index'))
            ->assertOk()
            ->assertSee('Admin Operasional')
            ->assertDontSee('value="'.$superadminId.'" name="version"', false)
            ->assertViewHas('admins', fn ($admins): bool => $admins->total() === 1
                && (int) $admins->first()->id_admin === $adminId);
    }

    public function test_superadmin_dashboard_shows_database_counts_and_only_five_latest_superadmin_activities(): void
    {
        $superadminId = $this->createAccount('Superadmin Pelaku', 'root-dashboard', 'superadmin');
        $this->createAccount('Admin Aktif', 'active-dashboard', 'admin');
        $inactiveAdminId = $this->createAccount('Admin Nonaktif', 'inactive-dashboard', 'admin');
        DB::table('admin')->where('id_admin', $inactiveAdminId)->update(['is_active' => false]);

        foreach (range(1, 6) as $number) {
            $this->insertSuperadminActivity(
                $superadminId,
                'Aktivitas '.$number,
                'superadmin.admin.created',
                '2026-11-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT).' 10:00:00'
            );
        }
        $this->insertSuperadminActivity(
            $inactiveAdminId,
            'Reset pegawai',
            'admin.password_reset.completed',
            '2026-11-26 12:00:00',
            'admin'
        );

        $this->asSuperadmin($superadminId)
            ->get(route('superadmin.dashboard'))
            ->assertOk()
            ->assertSee('>2</strong>', false)
            ->assertSee('>1</strong>', false)
            ->assertSee('Aktivitas Terbaru')
            ->assertDontSee('Akses cepat')
            ->assertSee('Superadmin Pelaku')
            ->assertSee('Aktivitas 6')
            ->assertSee('Aktivitas 2')
            ->assertDontSee('Aktivitas 1')
            ->assertDontSee('Reset pegawai')
            ->assertSee(route('superadmin.admins.index'), false)
            ->assertViewHas('recentActivities', fn ($activities): bool => $activities->count() === 5
                && $activities->first()->admin_name === 'Superadmin Pelaku'
                && $activities->first()->description === 'Menambahkan Admin Aktivitas 6');
    }

    public function test_superadmin_dashboard_displays_informative_empty_activity_state(): void
    {
        $superadminId = $this->createAccount('Superadmin', 'root-empty', 'superadmin');

        $this->asSuperadmin($superadminId)
            ->get(route('superadmin.dashboard'))
            ->assertOk()
            ->assertSee('Belum ada aktivitas tercatat')
            ->assertSee('Aktivitas pengelolaan Admin akan muncul di sini.')
            ->assertViewHas('adminStats', [
                'total' => 0,
                'active' => 0,
                'inactive' => 0,
            ]);
    }

    private function createAccount(string $name, string $username, string $role, ?string $email = null): int
    {
        return (int) DB::table('admin')->insertGetId([
            'nama' => $name,
            'username' => $username,
            'password' => Hash::make('existing-password'),
            'role' => $role,
            'is_active' => true,
            'email' => $email,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_admin');
    }

    private function asSuperadmin(int $id)
    {
        return $this->withSession([
            'actor_role' => 'superadmin',
            'actor_id' => $id,
            'actor_name' => 'Superadmin',
        ]);
    }

    private function assertAudit(string $action, int $actorId, int $targetId): void
    {
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_id' => $actorId,
            'actor_role' => $action === 'admin.password_reset.completed' ? 'admin' : 'superadmin',
            'action' => $action,
        ]);

        $metadata = json_decode(
            DB::table('admin_activity_logs')->where('action', $action)->latest('id')->value('metadata'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $this->assertSame($targetId, (int) ($metadata['target_admin_id'] ?? 0));
    }

    private function insertSuperadminActivity(
        int $actorId,
        string $adminName,
        string $action,
        string $createdAt,
        string $role = 'superadmin'
    ): void {
        DB::table('admin_activity_logs')->insert([
            'admin_id' => $actorId,
            'admin_name' => $role === 'superadmin' ? 'Superadmin Pelaku' : $adminName,
            'actor_role' => $role,
            'action' => $action,
            'submission_id' => null,
            'before_status' => null,
            'after_status' => null,
            'before_result_file' => null,
            'after_result_file' => null,
            'metadata' => json_encode([
                'target_admin_id' => $actorId,
                'username' => $adminName,
            ], JSON_THROW_ON_ERROR),
            'ip_address' => null,
            'user_agent' => null,
            'created_at' => $createdAt,
        ]);
    }
}
