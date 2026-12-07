<?php

namespace Tests\Feature;

use App\Jobs\SendConfiguredEmail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SubmissionResultRepairTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('form_pengajuan', function (Blueprint $table): void {
            $table->increments('id_pengajuan');
            $table->unsignedInteger('id_registrasi')->nullable();
            $table->string('jurusan')->nullable();
            $table->string('nama_lengkap');
            $table->string('nim_nip');
            $table->string('email')->nullable();
            $table->string('no_hp')->nullable();
            $table->string('tujuan_cek')->nullable();
            $table->string('jenis_pengaju');
            $table->string('jenis_pengajuan')->nullable();
            $table->string('judul_karya');
            $table->string('file_karya')->nullable();
            $table->string('file_sk')->nullable();
            $table->string('ss_ig_perpus')->nullable();
            $table->string('ss_ig_cinta_pustaka')->nullable();
            $table->string('ss_tiktok_cinta_pustaka')->nullable();
            $table->string('status');
            $table->text('alasan_penolakan')->nullable();
            $table->string('file_hasil_cek')->nullable();
            $table->timestamp('result_notification_read_at')->nullable();
            $table->timestamp('hasil_email_sent_at')->nullable();
            $table->dateTime('tanggal_pengajuan');
        });
        Schema::create('registrasi', function (Blueprint $table): void {
            $table->increments('id_registrasi');
            $table->string('nip')->nullable();
            $table->string('status');
        });
        Schema::create('admin_submission_result_changes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('submission_id')->index();
            $table->unsignedInteger('admin_id')->nullable();
            $table->string('admin_name', 150);
            $table->timestamp('changed_at');
        });
        Schema::create('applicant_profiles', function (Blueprint $table): void {
            $table->id();
            $table->string('actor_role', 20);
            $table->string('actor_identity', 100);
            $table->string('nama_lengkap', 100)->nullable();
            $table->string('email');
            $table->string('no_hp');
            $table->string('jurusan');
            $table->string('ss_ig_perpus');
            $table->string('ss_ig_cinta_pustaka');
            $table->string('ss_tiktok_cinta_pustaka');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['actor_role', 'actor_identity']);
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
        Schema::create('submission_result_repair_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('submission_id')->index();
            $table->string('requester_role', 30);
            $table->string('requester_identity', 100);
            $table->text('reason');
            $table->string('status', 30)->default('menunggu_diproses');
            $table->string('previous_result_path', 255);
            $table->string('replacement_result_path', 255)->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unsignedInteger('admin_id')->nullable();
            $table->string('admin_name', 150)->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('admin_read_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();
            $table->index(['submission_id', 'status']);
        });
        Schema::create('submission_result_repair_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('repair_request_id')->index();
            $table->string('actor_role', 30);
            $table->unsignedInteger('actor_id')->nullable();
            $table->string('actor_name', 150);
            $table->string('action', 30);
            $table->text('note')->nullable();
            $table->timestamp('created_at');
        });

        Queue::fake([SendConfiguredEmail::class]);
        Config::set('documents.malware_scanner.binary', '');
        Storage::fake('local');
        DB::table('registrasi')->insert([
            'id_registrasi' => 77,
            'nip' => 'NIP-STAFF-77',
            'status' => 'disetujui',
        ]);
        Storage::disk('local')->put('hasil/hasil-awal.pdf', "%PDF-1.4\nhasil awal");
        $this->createApplicantProfile('mahasiswa', '20260001', 'mahasiswa');
        $this->createApplicantProfile('dosen', 'NIP-DOSEN-01', 'dosen');
        $this->createApplicantProfile('staff', 'NIP-STAFF-77', 'staff');
    }

    public function test_applicant_can_submit_one_active_repair_request_and_see_its_status(): void
    {
        $submissionId = $this->createSubmission('mahasiswa', '20260001');

        $this->asApplicant('mahasiswa', '20260001')
            ->post(route('pengecekan-saya.result-repairs.store', $submissionId), ['reason' => 'Dokumen hasil yang diterima bukan milik pengajuan saya.'])
            ->assertRedirect(route('pengecekan-saya.index'))
            ->assertSessionHas('result_repair_status');

        $repair = DB::table('submission_result_repair_requests')->first();
        $this->assertSame('menunggu_diproses', $repair->status);
        $this->assertSame('hasil/hasil-awal.pdf', $repair->previous_result_path);
        $this->assertDatabaseHas('submission_result_repair_events', [
            'repair_request_id' => $repair->id,
            'action' => 'requested',
            'note' => 'Dokumen hasil yang diterima bukan milik pengajuan saya.',
        ]);
        $this->assertDatabaseHas('email_outbox', ['template_key' => 'result_repair_status', 'status' => 'queued']);

        $this->asApplicant('mahasiswa', '20260001')
            ->from(route('pengecekan-saya.index'))
            ->post(route('pengecekan-saya.result-repairs.store', $submissionId), ['reason' => 'Permintaan duplikat'])
            ->assertRedirect(route('pengecekan-saya.index'))
            ->assertSessionHasErrors('reason');

        $this->createApplicantProfile('mahasiswa', '20269999', 'mahasiswa-other');
        $this->asApplicant('mahasiswa', '20269999')
            ->post(route('pengecekan-saya.result-repairs.store', $submissionId), ['reason' => 'Akses bukan milik saya'])
            ->assertNotFound();

        $this->asApplicant('mahasiswa', '20260001')
            ->get(route('pengecekan-saya.index'))
            ->assertOk()
            ->assertSee('Permintaan Perbaikan Hasil')
            ->assertSee('Menunggu Diproses')
            ->assertSee('Dokumen hasil yang diterima bukan milik pengajuan saya.');
    }

    public function test_admin_dashboard_links_to_detail_and_standard_result_edit_completes_repair(): void
    {
        $submissionId = $this->createSubmission('mahasiswa', '20260001');
        $this->asApplicant('mahasiswa', '20260001')
            ->post(route('pengecekan-saya.result-repairs.store', $submissionId), ['reason' => 'File hasil tidak sesuai.']);
        $repairId = (int) DB::table('submission_result_repair_requests')->value('id');

        $this->asAdmin()->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Permintaan Perbaikan Hasil')
            ->assertSee('Mahasiswa Contoh')
            ->assertSee(route('admin.submissions.show', $submissionId), false)
            ->assertSee('Baru');
        $this->assertDatabaseHas('submission_result_repair_requests', [
            'id' => $repairId,
            'admin_read_at' => null,
        ]);

        $this->asAdmin()->get(route('admin.submissions.show', $submissionId))
            ->assertOk()
            ->assertSee('Permintaan Perbaikan dari Pengaju')
            ->assertSee('File hasil tidak sesuai.')
            ->assertSee(route('admin.submissions.file', [$submissionId, 'file_hasil_cek']), false)
            ->assertDontSee('Tindakan permintaan')
            ->assertDontSee('Unduh hasil sebelumnya')
            ->assertDontSee('Tolak Permintaan');
        $this->assertNotNull(DB::table('submission_result_repair_requests')->where('id', $repairId)->value('admin_read_at'));

        $this->asAdmin()->post(route('admin.submissions.result.replace', $submissionId), [
            'hasil_pengganti' => UploadedFile::fake()->createWithContent(
                'hasil-benar.pdf',
                "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF"
            ),
        ])->assertRedirect();

        $newPath = DB::table('form_pengajuan')->where('id_pengajuan', $submissionId)->value('file_hasil_cek');
        $this->assertNotSame('hasil/hasil-awal.pdf', $newPath);
        Storage::disk('local')->assertExists('hasil/hasil-awal.pdf');
        Storage::disk('local')->assertExists($newPath);
        $this->assertSame('selesai', DB::table('form_pengajuan')->where('id_pengajuan', $submissionId)->value('status'));
        $this->assertDatabaseHas('submission_result_repair_requests', [
            'id' => $repairId,
            'status' => 'selesai',
            'previous_result_path' => 'hasil/hasil-awal.pdf',
            'replacement_result_path' => $newPath,
        ]);
        $this->assertDatabaseHas('admin_submission_result_changes', ['submission_id' => $submissionId]);
        $this->assertDatabaseHas('email_outbox', [
            'template_key' => 'result_replacement',
            'recipient' => 'pengaju@example.test',
            'status' => 'queued',
        ]);

        $this->asApplicant('mahasiswa', '20260001')
            ->get(route('pengecekan-saya.index', ['detail' => $submissionId]))
            ->assertOk()
            ->assertSee('data-submission-detail-modal open', false)
            ->assertSee('Selesai')
            ->assertSee('File hasil tidak sesuai.')
            ->assertSee('Hasil terbaru tersedia');
    }

    public function test_admin_cannot_reject_request_or_use_duplicate_previous_result_download(): void
    {
        $submissionId = $this->createSubmission('dosen', 'NIP-DOSEN-01');
        $this->asApplicant('dosen', 'NIP-DOSEN-01')
            ->post(route('pengecekan-saya.result-repairs.store', $submissionId), ['reason' => 'Mohon diperbaiki.']);
        $repairId = (int) DB::table('submission_result_repair_requests')->value('id');

        $this->asAdmin()->get(route('admin.submissions.show', $submissionId))
            ->assertOk()
            ->assertSee('Permintaan Perbaikan dari Pengaju')
            ->assertDontSee('Tindakan permintaan')
            ->assertDontSee('Tolak Permintaan')
            ->assertDontSee('Unduh hasil sebelumnya');

        $this->asAdmin()
            ->post("/admin/pengajuan/{$submissionId}/perbaikan/{$repairId}/tolak", [
                'rejection_reason' => 'Tidak sesuai.',
            ])
            ->assertNotFound();
        $this->asAdmin()
            ->get("/admin/pengajuan/{$submissionId}/perbaikan/{$repairId}/hasil-sebelumnya")
            ->assertNotFound();

        $this->assertDatabaseHas('submission_result_repair_requests', [
            'id' => $repairId,
            'status' => 'menunggu_diproses',
        ]);
    }

    public function test_staff_uses_registration_ownership_for_repair_requests(): void
    {
        $submissionId = $this->createSubmission('staff', 'NIP-STAFF-77', 77);

        $this->asApplicant('staff', null, 77)
            ->post(route('pengecekan-saya.result-repairs.store', $submissionId), ['reason' => 'Hasil salah lampiran.'])
            ->assertRedirect(route('pengecekan-saya.index'));

        $this->assertDatabaseHas('submission_result_repair_requests', [
            'submission_id' => $submissionId,
            'requester_role' => 'staff',
            'requester_identity' => 'NIP-STAFF-77',
            'status' => 'menunggu_diproses',
        ]);
    }

    public function test_request_requires_an_available_result_and_replacement_rejects_a_changed_previous_result(): void
    {
        $submissionId = $this->createSubmission('mahasiswa', '20260001');
        DB::table('form_pengajuan')->where('id_pengajuan', $submissionId)->update([
            'status' => 'diproses',
            'file_hasil_cek' => null,
        ]);
        $this->asApplicant('mahasiswa', '20260001')
            ->post(route('pengecekan-saya.result-repairs.store', $submissionId), ['reason' => 'Hasil belum tersedia'])
            ->assertStatus(409);
        $this->assertSame(0, DB::table('submission_result_repair_requests')->count());

        DB::table('form_pengajuan')->where('id_pengajuan', $submissionId)->update([
            'status' => 'selesai',
            'file_hasil_cek' => 'hasil/hasil-awal.pdf',
        ]);
        $this->asApplicant('mahasiswa', '20260001')
            ->post(route('pengecekan-saya.result-repairs.store', $submissionId), ['reason' => 'Hasil perlu dikoreksi.']);
        Storage::disk('local')->put('hasil/hasil-lainnya.pdf', "%PDF-1.4\nhasil lainnya");
        DB::table('form_pengajuan')->where('id_pengajuan', $submissionId)->update([
            'file_hasil_cek' => 'hasil/hasil-lainnya.pdf',
        ]);
        $this->asAdmin()
            ->post(route('admin.submissions.result.replace', $submissionId), [
                'hasil_pengganti' => UploadedFile::fake()->createWithContent(
                    'hasil-lain.pdf',
                    "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF"
                ),
            ])
            ->assertStatus(409);

        $this->assertSame('hasil/hasil-lainnya.pdf', DB::table('form_pengajuan')->where('id_pengajuan', $submissionId)->value('file_hasil_cek'));
        Storage::disk('local')->assertExists('hasil/hasil-awal.pdf');
        Storage::disk('local')->assertExists('hasil/hasil-lainnya.pdf');
    }

    private function createSubmission(string $role, string $identity, ?int $registrationId = null): int
    {
        return (int) DB::table('form_pengajuan')->insertGetId([
            'id_registrasi' => $registrationId,
            'nama_lengkap' => $role === 'mahasiswa' ? 'Mahasiswa Contoh' : ucfirst($role).' Contoh',
            'nim_nip' => $identity,
            'email' => 'pengaju@example.test',
            'jenis_pengaju' => $role,
            'jenis_pengajuan' => $role === 'mahasiswa' ? 'skripsi' : null,
            'judul_karya' => 'Analisis SILACEK',
            'status' => 'selesai',
            'file_hasil_cek' => 'hasil/hasil-awal.pdf',
            'tanggal_pengajuan' => '2026-12-01 09:00:00',
        ]);
    }

    private function createApplicantProfile(string $role, string $identity, string $folder): void
    {
        $proofs = [];
        foreach (['ss_ig_perpus', 'ss_ig_cinta_pustaka', 'ss_tiktok_cinta_pustaka'] as $field) {
            $path = "profil/{$folder}/{$field}.png";
            Storage::disk('local')->put($path, 'proof');
            $proofs[$field] = $path;
        }

        DB::table('applicant_profiles')->insert([
            'actor_role' => $role,
            'actor_identity' => $identity,
            'nama_lengkap' => ucfirst($role).' Contoh',
            'email' => 'pengaju@example.test',
            'no_hp' => '08123456789',
            'jurusan' => $role === 'dosen' ? 'UIN Siber Syekh Nurjati Cirebon' : 'Sistem Informasi',
            ...$proofs,
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function asApplicant(string $role, ?string $identity, ?int $actorId = null): static
    {
        return $this->withSession([
            'actor_role' => $role,
            'actor_name' => ucfirst($role).' Contoh',
            'actor_id' => $actorId,
            'actor_nim_nip' => $identity,
            'portal_token' => $role === 'staff' ? null : 'test-portal-token',
        ]);
    }

    private function asAdmin(): static
    {
        return $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ]);
    }
}
