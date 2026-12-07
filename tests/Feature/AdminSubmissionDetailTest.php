<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use App\Jobs\SendConfiguredEmail;
use Tests\TestCase;

class AdminSubmissionDetailTest extends TestCase
{
    private int $submissionId;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('form_pengajuan', function (Blueprint $table): void {
            $table->increments('id_pengajuan');
            $table->unsignedInteger('id_registrasi')->nullable();
            $table->unsignedInteger('id_admin')->nullable();
            $table->string('nama_lengkap');
            $table->string('nim_nip');
            $table->string('jurusan')->nullable();
            $table->string('email');
            $table->string('jenis_pengaju');
            $table->string('no_hp');
            $table->string('tujuan_cek');
            $table->string('jenis_pengajuan', 20)->nullable();
            $table->string('judul_karya');
            $table->string('file_karya')->nullable();
            $table->string('file_sk')->nullable();
            $table->string('ss_ig_perpus')->nullable();
            $table->string('ss_ig_cinta_pustaka')->nullable();
            $table->string('ss_tiktok_cinta_pustaka')->nullable();
            $table->string('file_hasil_cek')->nullable();
            $table->timestamp('result_notification_read_at')->nullable();
            $table->string('status');
            $table->text('alasan_penolakan')->nullable();
            $table->text('catatan_hasil')->nullable();
            $table->timestamp('hasil_email_sent_at')->nullable();
            $table->dateTime('tanggal_pengajuan');
        });
        Schema::create('registrasi', function (Blueprint $table): void {
            $table->increments('id_registrasi');
            $table->string('status');
        });
        Schema::create('admin_submission_result_changes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('submission_id')->index();
            $table->unsignedInteger('admin_id')->nullable();
            $table->string('admin_name', 150);
            $table->timestamp('changed_at');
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
        Queue::fake([SendConfiguredEmail::class]);
        DB::table('registrasi')->insert(['status' => 'menunggu']);

        Storage::fake('local');
        Storage::disk('local')->put('pengajuan/karya.pdf', '%PDF-1.4 karya contoh');
        Storage::disk('local')->put('pengajuan/sk.pdf', '%PDF-1.4 SK contoh');

        $this->submissionId = DB::table('form_pengajuan')->insertGetId([
            'nama_lengkap' => 'Nabila Putri',
            'nim_nip' => '202211021045',
            'jurusan' => 'Sistem Informasi',
            'email' => 'nabila@example.test',
            'jenis_pengaju' => 'mahasiswa',
            'no_hp' => '081234567890',
            'tujuan_cek' => 'Skripsi',
            'jenis_pengajuan' => 'skripsi',
            'judul_karya' => 'Analisis Kepuasan Pengguna',
            'file_karya' => 'pengajuan/karya.pdf',
            'file_sk' => 'pengajuan/sk.pdf',
            'status' => 'menunggu',
            'tanggal_pengajuan' => '2026-10-14 10:00:00',
        ]);
    }

    public function test_admin_can_view_submission_details_and_download_the_original_document(): void
    {
        $response = $this->asAdmin()->get(route('admin.submissions.show', $this->submissionId));

        $response
            ->assertOk()
            ->assertSee('aria-label="Breadcrumb"', false)
            ->assertSee('Ruang admin')
            ->assertSee('admin-nav-count">1', false)
            ->assertSee('Detail Pengajuan')
            ->assertSee('Informasi Pengaju')
            ->assertSee('Informasi Karya Ilmiah')
            ->assertSee('Hasil Pengecekan')
            ->assertSee('Dokumen Sedang Diverifikasi')
            ->assertSee('Pilih hasil pemeriksaan')
            ->assertSee('Nomor Handphone')
            ->assertSee('Jenis Pengguna')
            ->assertSee('Karya Ilmiah')
            ->assertSee('SK')
            ->assertSee('Lihat &amp; Unduh', false)
            ->assertSee('data-result-card', false)
            ->assertSee('hidden', false)
            ->assertDontSee('Lihat Dokumen')
            ->assertDontSee('Simpan Perubahan Status')
            ->assertSee('Nabila Putri')
            ->assertSee('Analisis Kepuasan Pengguna')
            ->assertDontSee('catatan_hasil')
            ->assertDontSee('similarity');

        $this->assertSame('diproses', DB::table('form_pengajuan')->value('status'));

        $this->asAdmin()
            ->get(route('admin.submissions.file', [$this->submissionId, 'file_karya']))
            ->assertOk();

        $this->asAdmin()
            ->get(route('admin.submissions.file', [$this->submissionId, 'file_karya', 'preview']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline; filename=Skripsi_Nabila_Putri.pdf');

        $this->asAdmin()
            ->get(route('admin.submissions.file', [$this->submissionId, 'file_sk']))
            ->assertOk();

        $this->asAdmin()
            ->get(route('admin.submissions.file', [$this->submissionId, 'file_sk', 'preview']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename=SK_Nabila_Putri.pdf');
    }

    public function test_admin_detail_hides_supporting_document_for_faculty_and_staff(): void
    {
        Storage::disk('local')->put('pengajuan/pendukung.pdf', '%PDF-1.4 file pendukung');
        foreach (['dosen' => 'Dosen', 'staff' => 'Pegawai'] as $role => $label) {
            $submissionId = DB::table('form_pengajuan')->insertGetId([
                'nama_lengkap' => $label.' Contoh',
                'nim_nip' => $role === 'dosen' ? '19800101' : '19800102',
                'jurusan' => 'Sistem Informasi',
                'email' => strtolower($label).'@example.test',
                'jenis_pengaju' => $role,
                'no_hp' => '081234567890',
                'tujuan_cek' => 'Penelitian',
                'jenis_pengajuan' => 'skripsi',
                'judul_karya' => 'Penelitian '.$label,
                'file_karya' => 'pengajuan/karya.pdf',
                'file_sk' => 'pengajuan/pendukung.pdf',
                'status' => 'menunggu',
                'tanggal_pengajuan' => '2026-10-14 10:00:00',
            ]);

            $this->asAdmin()->get(route('admin.submissions.show', $submissionId))
                ->assertOk()
                ->assertSee('File Karya Ilmiah')
                ->assertDontSee('File Pendukung Penelitian')
                ->assertDontSee(route('admin.submissions.file', [$submissionId, 'file_sk', 'preview']), false)
                ->assertDontSee('<dt>Jenis Karya Ilmiah</dt>', false)
                ->assertDontSee('Jenis Pengajuan', false);

            $this->asAdmin()
                ->get(route('admin.submissions.file', [$submissionId, 'file_sk']))
                ->assertOk()
                ->assertHeader('Content-Disposition', 'attachment; filename=File_Pendukung_Penelitian_'.$label.'_Contoh.pdf');
        }
    }

    public function test_admin_detail_hides_sk_for_student_proposal(): void
    {
        Storage::disk('local')->put('pengajuan/proposal-sk-legacy.pdf', '%PDF-1.4 legacy SK');
        $submissionId = DB::table('form_pengajuan')->insertGetId([
            'nama_lengkap' => 'Mahasiswa Proposal',
            'nim_nip' => '20260102',
            'jurusan' => 'Sistem Informasi',
            'email' => 'proposal@example.test',
            'jenis_pengaju' => 'mahasiswa',
            'no_hp' => '081234567890',
            'tujuan_cek' => 'Penelitian',
            'jenis_pengajuan' => 'proposal',
            'judul_karya' => 'Proposal Contoh',
            'file_karya' => 'pengajuan/karya.pdf',
            'file_sk' => 'pengajuan/proposal-sk-legacy.pdf',
            'status' => 'menunggu',
            'tanggal_pengajuan' => '2026-10-14 10:00:00',
        ]);

        $this->asAdmin()->get(route('admin.submissions.show', $submissionId))
            ->assertOk()
            ->assertSee('File Karya Ilmiah')
            ->assertDontSee('>SK<', false)
            ->assertDontSee(route('admin.submissions.file', [$submissionId, 'file_sk', 'preview']), false);
    }

    public function test_admin_can_preview_saved_social_follow_proofs_without_leaving_the_detail_page(): void
    {
        $proofPath = UploadedFile::fake()->image('proof.png')->store('pengajuan/proofs', 'local');
        DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->update([
            'ss_ig_perpus' => $proofPath,
            'ss_ig_cinta_pustaka' => $proofPath,
            'ss_tiktok_cinta_pustaka' => $proofPath,
        ]);

        $this->asAdmin()->get(route('admin.submissions.show', $this->submissionId))
            ->assertOk()
            ->assertSee('Bukti Mengikuti Akun Resmi')
            ->assertSee('Instagram Perpustakaan')
            ->assertSee('Instagram Cinta Pustaka')
            ->assertSee('TikTok Cinta Pustaka')
            ->assertSee('Lihat Bukti');

        $this->asAdmin()
            ->get(route('admin.submissions.file', [$this->submissionId, 'ss_tiktok_cinta_pustaka', 'preview']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'inline; filename=proof.png');
    }

    public function test_admin_can_review_and_download_a_docx_saved_with_a_generic_extension(): void
    {
        $docxContents = $this->createDocxContents();
        $docContents = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 32);
        Storage::disk('local')->put('pengajuan/karya-legacy.bin', $docxContents);
        Storage::disk('local')->put('pengajuan/sk-legacy.bin', $docContents);
        DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->update([
            'file_karya' => 'pengajuan/karya-legacy.bin',
            'file_sk' => 'pengajuan/sk-legacy.bin',
        ]);

        $this->asAdmin()->get(route('admin.submissions.show', $this->submissionId))
            ->assertOk()
            ->assertSee('DOCX')
            ->assertSee('DOC')
            ->assertSee('data-file-extension="docx"', false)
            ->assertSee('data-file-extension="doc"', false);

        $this->asAdmin()
            ->get(route('admin.submissions.file', [$this->submissionId, 'file_karya', 'preview']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->assertHeader('Content-Disposition', 'inline; filename=Skripsi_Nabila_Putri.docx')
            ->assertSee('word/document.xml');

        $this->asAdmin()
            ->get(route('admin.submissions.file', [$this->submissionId, 'file_karya']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->assertHeader('Content-Disposition', 'attachment; filename=Skripsi_Nabila_Putri.docx')
            ->assertSee('word/document.xml');

        $this->asAdmin()
            ->get(route('admin.submissions.file', [$this->submissionId, 'file_sk', 'preview']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/msword')
            ->assertHeader('Content-Disposition', 'inline; filename=SK_Nabila_Putri.doc');

        $this->asAdmin()
            ->get(route('admin.submissions.file', [$this->submissionId, 'file_sk']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/msword')
            ->assertHeader('Content-Disposition', 'attachment; filename=SK_Nabila_Putri.doc');
    }

    public function test_download_names_follow_the_saved_category_and_sanitize_the_applicant_name(): void
    {
        DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->update([
            'nama_lengkap' => 'Nabila, Putri & Co.',
            'tujuan_cek' => 'Proposal',
            'jenis_pengajuan' => 'proposal',
        ]);

        $this->asAdmin()
            ->get(route('admin.submissions.file', [$this->submissionId, 'file_karya']))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=Proposal_Nabila_Putri_Co.pdf');

        $this->asAdmin()
            ->get(route('admin.submissions.file', [$this->submissionId, 'file_sk']))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=SK_Nabila_Putri_Co.pdf');

        Storage::disk('local')->assertExists('pengajuan/karya.pdf');
        $this->assertSame('%PDF-1.4 karya contoh', Storage::disk('local')->get('pengajuan/karya.pdf'));
    }

    public function test_identical_download_names_still_serve_each_submissions_own_file(): void
    {
        Storage::disk('local')->put('pengajuan/karya-duplikat.pdf', '%PDF-1.4 karya berbeda');
        $duplicateId = DB::table('form_pengajuan')->insertGetId([
            'nama_lengkap' => 'Nabila Putri',
            'nim_nip' => '202211021046',
            'jurusan' => 'Sistem Informasi',
            'email' => 'nabila2@example.test',
            'jenis_pengaju' => 'mahasiswa',
            'no_hp' => '081234567891',
            'tujuan_cek' => 'Skripsi',
            'judul_karya' => 'Karya Kedua',
            'file_karya' => 'pengajuan/karya-duplikat.pdf',
            'status' => 'menunggu',
            'tanggal_pengajuan' => '2026-10-14 11:00:00',
        ]);

        $firstResponse = $this->asAdmin()
            ->get(route('admin.submissions.file', [$this->submissionId, 'file_karya']));
        $secondResponse = $this->asAdmin()
            ->get(route('admin.submissions.file', [$duplicateId, 'file_karya']));

        $firstResponse->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=Skripsi_Nabila_Putri.pdf');
        $secondResponse->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=Skripsi_Nabila_Putri.pdf');
        $this->assertSame(
            '%PDF-1.4 karya contoh',
            file_get_contents($firstResponse->baseResponse->getFile()->getPathname())
        );
        $this->assertSame(
            '%PDF-1.4 karya berbeda',
            file_get_contents($secondResponse->baseResponse->getFile()->getPathname())
        );
    }

    public function test_rejection_requires_a_reason_and_processing_cannot_be_selected_manually(): void
    {
        $this->asAdmin()
            ->post(route('admin.submissions.status', $this->submissionId), [
                'status' => 'ditolak',
                'alasan_penolakan' => '   ',
            ])
            ->assertSessionHasErrors('alasan_penolakan');

        $this->assertSame('menunggu', DB::table('form_pengajuan')->value('status'));

        $this->asAdmin()
            ->post(route('admin.submissions.status', $this->submissionId), [
                'status' => 'ditolak',
                'alasan_penolakan' => 'Dokumen belum lengkap.',
            ])
            ->assertRedirect(route('admin.submissions.show', $this->submissionId));

        $this->asAdmin()
            ->post(route('admin.submissions.status', $this->submissionId), [
                'status' => 'diproses',
            ])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('form_pengajuan', [
            'id_pengajuan' => $this->submissionId,
            'status' => 'ditolak',
            'alasan_penolakan' => 'Dokumen belum lengkap.',
        ]);
    }

    public function test_uploaded_pdf_is_saved_before_completion_and_notified(): void
    {
        $this->asAdmin()
            ->post(route('admin.submissions.status', $this->submissionId), [
                'status' => 'selesai',
                'laporan_hasil' => UploadedFile::fake()->createWithContent('laporan.pdf', "%PDF-1.4\nhasil"),
            ])
            ->assertRedirect(route('admin.submissions.show', $this->submissionId));

        $record = DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->first();

        $this->assertSame('selesai', $record->status);
        $this->assertNull($record->catatan_hasil);
        $this->assertNotNull($record->file_hasil_cek);
        $this->assertNull($record->hasil_email_sent_at);
        $this->assertDatabaseHas('email_outbox', [
            'dedupe_key' => 'result:'.$this->submissionId,
            'recipient' => 'nabila@example.test',
            'status' => 'queued',
        ]);
        $delivery = DB::table('email_outbox')->where('dedupe_key', 'result:'.$this->submissionId)->first();
        $variables = json_decode($delivery->variables, true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayNotHasKey('tautan_hasil', $variables);
        $this->assertArrayNotHasKey('tautan_website', $variables);
        $this->assertStringNotContainsString($record->file_hasil_cek, $delivery->variables);
        Queue::assertPushed(
            SendConfiguredEmail::class,
            fn (SendConfiguredEmail $job): bool => $job->submissionId === $this->submissionId
        );
        Storage::disk('local')->assertExists($record->file_hasil_cek);

        $this->asAdmin()
            ->get(route('admin.submissions.file', [$this->submissionId, 'file_hasil_cek']))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="Dokumen Hasil Pengecekan Mahasiswa.pdf"');

        $this->withSession([
            'actor_role' => 'mahasiswa',
            'actor_id' => 2,
            'actor_nim_nip' => '202211021045',
        ])->get(route('pengecekan-saya.file', [$this->submissionId, 'file_hasil_cek']))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="Dokumen Hasil Pengecekan Mahasiswa.pdf"');

        foreach ([
            'dosen' => 'Dokumen Hasil Pengecekan Dosen.pdf',
            'staff' => 'Dokumen Hasil Pengecekan Staff.pdf',
        ] as $role => $filename) {
            DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->update([
                'jenis_pengaju' => $role,
                'id_registrasi' => $role === 'staff' ? 2 : null,
            ]);

            $this->withSession([
                'actor_role' => $role,
                'actor_id' => 2,
                'actor_nim_nip' => '202211021045',
            ])->get(route('pengecekan-saya.file', [$this->submissionId, 'file_hasil_cek']))
                ->assertOk()
                ->assertHeader('Content-Disposition', 'attachment; filename="'.$filename.'"');
        }

        $this->assertSame("%PDF-1.4\nhasil", Storage::disk('local')->get($record->file_hasil_cek));
    }

    public function test_non_pdf_result_is_rejected_without_completing_the_submission(): void
    {
        $this->asAdmin()
            ->post(route('admin.submissions.status', $this->submissionId), [
                'status' => 'selesai',
                'laporan_hasil' => UploadedFile::fake()->create('laporan.txt', 10, 'text/plain'),
            ])
            ->assertSessionHasErrors('laporan_hasil');

        $this->assertDatabaseHas('form_pengajuan', [
            'id_pengajuan' => $this->submissionId,
            'status' => 'menunggu',
            'file_hasil_cek' => null,
        ]);
    }

    public function test_submission_cannot_be_marked_complete_without_an_available_report(): void
    {
        $this->asAdmin()
            ->post(route('admin.submissions.status', $this->submissionId), ['status' => 'selesai'])
            ->assertSessionHasErrors('laporan_hasil');

        $this->assertSame('menunggu', DB::table('form_pengajuan')->value('status'));
    }

    public function test_result_email_is_queued_without_affecting_completed_status(): void
    {
        $this->asAdmin()
            ->post(route('admin.submissions.status', $this->submissionId), [
                'status' => 'selesai',
                'laporan_hasil' => UploadedFile::fake()->createWithContent('laporan.pdf', "%PDF-1.4\nhasil"),
            ])
            ->assertRedirect(route('admin.submissions.show', $this->submissionId))
            ->assertSessionMissing('notification_failed');

        $record = DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->first();
        $this->assertSame('selesai', $record->status);
        $this->assertNull($record->hasil_email_sent_at);
        Storage::disk('local')->assertExists($record->file_hasil_cek);
        $this->assertDatabaseHas('email_outbox', [
            'dedupe_key' => 'result:'.$this->submissionId,
            'status' => 'queued',
        ]);
    }

    public function test_repeated_result_notification_does_not_create_duplicate_queue_entries(): void
    {
        Storage::disk('local')->put('hasil-pengecekan/'.$this->submissionId.'/laporan.pdf', '%PDF-1.4 hasil');
        DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->update([
            'file_hasil_cek' => 'hasil-pengecekan/'.$this->submissionId.'/laporan.pdf',
            'status' => 'selesai',
        ]);
        $this->asAdmin()
            ->post(route('admin.submissions.notification', $this->submissionId))
            ->assertRedirect(route('admin.submissions.show', $this->submissionId))
            ->assertSessionMissing('notification_failed');

        $this->assertDatabaseHas('form_pengajuan', [
            'id_pengajuan' => $this->submissionId,
            'status' => 'selesai',
            'file_hasil_cek' => 'hasil-pengecekan/'.$this->submissionId.'/laporan.pdf',
            'hasil_email_sent_at' => null,
        ]);
        Storage::disk('local')->assertExists('hasil-pengecekan/'.$this->submissionId.'/laporan.pdf');
        $this->assertSame(1, DB::table('email_outbox')->where('dedupe_key', 'result:'.$this->submissionId)->count());
    }

    public function test_admin_can_replace_completed_result_and_queue_notification(): void
    {
        $oldPath = 'hasil-pengecekan/'.$this->submissionId.'/hasil-lama.pdf';
        Storage::disk('local')->put($oldPath, '%PDF-1.4 hasil lama');
        DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->update([
            'file_hasil_cek' => $oldPath,
            'status' => 'selesai',
            'catatan_hasil' => 'Catatan tetap',
            'hasil_email_sent_at' => now()->subDay(),
            'result_notification_read_at' => now()->subDay(),
        ]);
        $this->asAdmin()
            ->post(route('admin.submissions.result.replace', $this->submissionId), [
                'hasil_pengganti' => UploadedFile::fake()->createWithContent('hasil-baru.pdf', "%PDF-1.4\nhasil terbaru"),
            ])
            ->assertRedirect(route('admin.submissions.show', $this->submissionId))
            ->assertSessionMissing('notification_failed');

        $updated = DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->first();
        $this->assertSame('selesai', $updated->status);
        $this->assertSame('Catatan tetap', $updated->catatan_hasil);
        $this->assertSame('2026-10-14 10:00:00', $updated->tanggal_pengajuan);
        $this->assertNull($updated->hasil_email_sent_at);
        $this->assertNull($updated->result_notification_read_at);
        $this->assertNotSame($oldPath, $updated->file_hasil_cek);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($updated->file_hasil_cek);
        $this->assertSame("%PDF-1.4\nhasil terbaru", Storage::disk('local')->get($updated->file_hasil_cek));
        $this->assertDatabaseHas('admin_submission_result_changes', [
            'submission_id' => $this->submissionId,
            'admin_id' => 1,
            'admin_name' => 'Admin SILACEK',
        ]);
        $this->asAdmin()->get(route('admin.submissions.show', $this->submissionId))
            ->assertOk()
            ->assertSee('Edit Hasil Pengecekan')
            ->assertSee('data-selected-file', false)
            ->assertSee('Dokumen Hasil Pengecekan Mahasiswa.pdf')
            ->assertDontSee(basename($updated->file_hasil_cek))
            ->assertDontSee('Riwayat Perubahan Hasil')
            ->assertDontSee('Admin mengganti dokumen hasil pengecekan.');
        $this->asAdmin()
            ->post(route('admin.submissions.notification', $this->submissionId))
            ->assertRedirect(route('admin.submissions.show', $this->submissionId))
            ->assertSessionMissing('notification_failed');

        $this->assertNull(DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->value('hasil_email_sent_at'));
        $this->assertDatabaseHas('email_outbox', [
            'dedupe_key' => 'result-replacement:'.$this->submissionId.':1',
            'status' => 'queued',
        ]);
        $this->asAdmin()
            ->post(route('admin.submissions.notification', $this->submissionId))
            ->assertRedirect(route('admin.submissions.show', $this->submissionId))
            ->assertSessionMissing('notification_failed');
        $this->assertSame(
            1,
            DB::table('email_outbox')->where('dedupe_key', 'result-replacement:'.$this->submissionId.':1')->count()
        );
    }

    public function test_repeated_result_replacements_delete_each_superseded_file_and_record_each_change(): void
    {
        $oldPath = 'hasil-pengecekan/'.$this->submissionId.'/hasil-lama.pdf';
        Storage::disk('local')->put($oldPath, '%PDF-1.4 hasil lama');
        DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->update([
            'file_hasil_cek' => $oldPath,
            'status' => 'selesai',
        ]);
        $this->asAdmin()->post(route('admin.submissions.result.replace', $this->submissionId), [
            'hasil_pengganti' => UploadedFile::fake()->createWithContent('hasil-kedua.pdf', '%PDF-1.4 hasil kedua'),
        ])->assertRedirect(route('admin.submissions.show', $this->submissionId));
        $secondPath = DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->value('file_hasil_cek');
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($secondPath);

        $this->asAdmin()->post(route('admin.submissions.result.replace', $this->submissionId), [
            'hasil_pengganti' => UploadedFile::fake()->createWithContent('hasil-ketiga.pdf', '%PDF-1.4 hasil ketiga'),
        ])->assertRedirect(route('admin.submissions.show', $this->submissionId));
        $thirdPath = DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->value('file_hasil_cek');

        $this->assertNotSame($secondPath, $thirdPath);
        Storage::disk('local')->assertMissing($secondPath);
        Storage::disk('local')->assertExists($thirdPath);
        $this->assertSame(2, DB::table('admin_submission_result_changes')->where('submission_id', $this->submissionId)->count());
        $this->assertSame('selesai', DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->value('status'));
    }

    public function test_completed_result_cannot_be_replaced_through_the_initial_completion_form(): void
    {
        $oldPath = 'hasil-pengecekan/'.$this->submissionId.'/hasil-lama.pdf';
        Storage::disk('local')->put($oldPath, '%PDF-1.4 hasil lama');
        DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->update([
            'file_hasil_cek' => $oldPath,
            'status' => 'selesai',
        ]);
        $this->asAdmin()
            ->post(route('admin.submissions.status', $this->submissionId), [
                'status' => 'selesai',
                'laporan_hasil' => UploadedFile::fake()->createWithContent('hasil-tidak-sengaja.pdf', '%PDF-1.4 bukan penggantian'),
            ])
            ->assertRedirect(route('admin.submissions.show', $this->submissionId))
            ->assertSessionHas('status_saved', 'Hasil sudah tersedia. Gunakan Edit Hasil Pengecekan untuk mengganti dokumen.');

        $this->assertSame($oldPath, DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->value('file_hasil_cek'));
        Storage::disk('local')->assertExists($oldPath);
        $this->assertSame(0, DB::table('admin_submission_result_changes')->count());
    }

    public function test_invalid_result_replacement_keeps_the_existing_file_and_status(): void
    {
        $this->asAdmin()
            ->post(route('admin.submissions.result.replace', $this->submissionId), [
                'hasil_pengganti' => UploadedFile::fake()->createWithContent('hasil.pdf', '%PDF-1.4 hasil'),
            ])
            ->assertStatus(409);

        $oldPath = 'hasil-pengecekan/'.$this->submissionId.'/hasil-lama.pdf';
        Storage::disk('local')->put($oldPath, '%PDF-1.4 hasil lama');
        DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->update([
            'file_hasil_cek' => $oldPath,
            'status' => 'selesai',
        ]);

        $this->asAdmin()
            ->from(route('admin.submissions.show', $this->submissionId))
            ->post(route('admin.submissions.result.replace', $this->submissionId), [
                'hasil_pengganti' => UploadedFile::fake()->create('hasil-bukan-pdf.docx', 20),
            ])
            ->assertRedirect(route('admin.submissions.show', $this->submissionId))
            ->assertSessionHasErrors('hasil_pengganti');

        $this->assertSame($oldPath, DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->value('file_hasil_cek'));
        $this->assertSame('selesai', DB::table('form_pengajuan')->where('id_pengajuan', $this->submissionId)->value('status'));
        Storage::disk('local')->assertExists($oldPath);
        $this->assertSame(0, DB::table('admin_submission_result_changes')->count());
    }

    private function asAdmin(): static
    {
        return $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ]);
    }

    private function createDocxContents(): string
    {
        $archivePath = tempnam(sys_get_temp_dir(), 'silacek-docx-test-');
        $this->assertIsString($archivePath);

        $archive = new \ZipArchive();
        $this->assertSame(true, $archive->open($archivePath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $this->assertTrue($archive->addFromString(
            '[Content_Types].xml',
            '<Types><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>'
        ));
        $this->assertTrue($archive->addFromString('word/document.xml', '<document>Review document</document>'));
        $this->assertTrue($archive->close());

        $contents = file_get_contents($archivePath);
        $this->assertIsString($contents);
        $this->assertTrue(unlink($archivePath));

        return $contents;
    }
}
