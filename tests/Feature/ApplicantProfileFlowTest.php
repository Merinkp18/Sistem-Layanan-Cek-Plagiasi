<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApplicantProfileFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
            $table->dateTime('tanggal_pengajuan');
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
        Queue::fake([\App\Jobs\SendConfiguredEmail::class]);

        Storage::fake('local');
        $proofImage = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/sXcAAAAASUVORK5CYII=',
            true
        );
        $this->assertNotFalse($proofImage);
        foreach (['ss_ig_perpus', 'ss_ig_cinta_pustaka', 'ss_tiktok_cinta_pustaka'] as $field) {
            Storage::disk('local')->put("profile-proofs/mahasiswa/identity/{$field}.png", $proofImage);
        }

        DB::table('applicant_profiles')->insert([
            'actor_role' => 'mahasiswa',
            'actor_identity' => '20260101',
            'email' => 'mahasiswa@example.test',
            'no_hp' => '081234567890',
            'jurusan' => 'Sistem Informasi',
            'ss_ig_perpus' => 'profile-proofs/mahasiswa/identity/ss_ig_perpus.png',
            'ss_ig_cinta_pustaka' => 'profile-proofs/mahasiswa/identity/ss_ig_cinta_pustaka.png',
            'ss_tiktok_cinta_pustaka' => 'profile-proofs/mahasiswa/identity/ss_tiktok_cinta_pustaka.png',
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_result_notifications_are_persisted_per_submission_and_results_remain_available(): void
    {
        $session = [
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ];
        Storage::disk('local')->put('hasil-pengecekan/1/hasil-pertama.pdf', '%PDF-1.4 result 1');
        $firstSubmission = DB::table('form_pengajuan')->insertGetId([
            'nama_lengkap' => 'Mahasiswa Contoh',
            'nim_nip' => '20260101',
            'jurusan' => 'Sistem Informasi',
            'email' => 'mahasiswa@example.test',
            'jenis_pengaju' => 'mahasiswa',
            'no_hp' => '081234567890',
            'tujuan_cek' => 'Lainnya',
            'judul_karya' => 'Hasil Pertama',
            'file_hasil_cek' => 'hasil-pengecekan/1/hasil-pertama.pdf',
            'status' => 'selesai',
            'tanggal_pengajuan' => now(),
        ]);

        $this->withSession($session)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-applicant-notification="'.$firstSubmission.'"', false)
            ->assertSee('href="'.route('pengecekan-saya.index', ['detail' => $firstSubmission]).'"', false)
            ->assertSee('Hasil pengecekan tersedia')
            ->assertDontSee('dashboard-result-note');

        $this->withSession($session)
            ->get(route('pengecekan-saya.index', ['detail' => $firstSubmission]))
            ->assertOk()
            ->assertSee('id="submission-detail-'.$firstSubmission.'"', false)
            ->assertSee('data-submission-detail-modal open', false);

        $this->assertNotNull(DB::table('form_pengajuan')
            ->where('id_pengajuan', $firstSubmission)
            ->value('result_notification_read_at'));
        $this->withSession($session)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-applicant-notification="'.$firstSubmission.'"', false)
            ->assertSee('Sudah dibaca')
            ->assertSee('0 belum dibaca');

        Storage::disk('local')->put('hasil-pengecekan/2/hasil-kedua.pdf', '%PDF-1.4 result 2');
        $secondSubmission = DB::table('form_pengajuan')->insertGetId([
            'nama_lengkap' => 'Mahasiswa Contoh',
            'nim_nip' => '20260101',
            'jurusan' => 'Sistem Informasi',
            'email' => 'mahasiswa@example.test',
            'jenis_pengaju' => 'mahasiswa',
            'no_hp' => '081234567890',
            'tujuan_cek' => 'Lainnya',
            'judul_karya' => 'Hasil Kedua',
            'file_hasil_cek' => 'hasil-pengecekan/2/hasil-kedua.pdf',
            'status' => 'selesai',
            'tanggal_pengajuan' => now(),
        ]);

        $this->withSession($session)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-applicant-notification="'.$secondSubmission.'"', false)
            ->assertSee('data-applicant-notification="'.$firstSubmission.'"', false)
            ->assertSee('1 belum dibaca');

        $this->withSession($session)->get(route('pengecekan-saya.file', [
            $secondSubmission,
            'file_hasil_cek',
        ]))->assertOk();
        $this->assertNotNull(DB::table('form_pengajuan')
            ->where('id_pengajuan', $secondSubmission)
            ->value('result_notification_read_at'));
        $this->withSession($session)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-applicant-notification="'.$secondSubmission.'"', false)
            ->assertSee('data-applicant-notification="'.$firstSubmission.'"', false)
            ->assertSee('0 belum dibaca');
        $this->withSession($session)->get(route('pengecekan-saya.index'))
            ->assertOk()
            ->assertSee('Unduh Hasil')
            ->assertSee(route('pengecekan-saya.file', [
                $firstSubmission,
                'file_hasil_cek',
            ]), false);
    }

    public function test_applicant_notification_center_and_read_all_work_for_each_submitter_role(): void
    {
        if (! Schema::hasTable('registrasi')) {
            Schema::create('registrasi', function (Blueprint $table): void {
                $table->increments('id_registrasi');
                $table->string('nip')->nullable();
                $table->string('status')->nullable();
            });
        }

        $roles = [
            ['role' => 'mahasiswa', 'identity' => '20260101', 'actor_id' => 1],
            ['role' => 'dosen', 'identity' => '19800101', 'actor_id' => 2],
            ['role' => 'staff', 'identity' => '19800102', 'actor_id' => 77],
        ];
        foreach (array_slice($roles, 1) as $role) {
            DB::table('applicant_profiles')->insert([
                'actor_role' => $role['role'],
                'actor_identity' => $role['identity'],
                'nama_lengkap' => ucfirst($role['role']).' Contoh',
                'email' => $role['role'].'@example.test',
                'no_hp' => '081234567890',
                'jurusan' => $role['role'] === 'dosen'
                    ? \App\Services\ApplicantProfileService::DOSEN_INSTITUTION
                    : 'Perpustakaan',
                'ss_ig_perpus' => 'profile-proofs/mahasiswa/identity/ss_ig_perpus.png',
                'ss_ig_cinta_pustaka' => 'profile-proofs/mahasiswa/identity/ss_ig_cinta_pustaka.png',
                'ss_tiktok_cinta_pustaka' => 'profile-proofs/mahasiswa/identity/ss_tiktok_cinta_pustaka.png',
                'completed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        DB::table('registrasi')->insert([
            'id_registrasi' => 77,
            'nip' => '19800102',
            'status' => 'disetujui',
        ]);

        foreach ($roles as $index => $role) {
            $resultPath = "hasil-pengecekan/role-{$index}/hasil.pdf";
            Storage::disk('local')->put($resultPath, '%PDF-1.4 result');
            $submissionId = DB::table('form_pengajuan')->insertGetId([
                'id_registrasi' => $role['role'] === 'staff' ? $role['actor_id'] : null,
                'nama_lengkap' => ucfirst($role['role']).' Contoh',
                'nim_nip' => $role['identity'],
                'jurusan' => 'Sistem Informasi',
                'email' => $role['role'].'@example.test',
                'jenis_pengaju' => $role['role'],
                'no_hp' => '081234567890',
                'tujuan_cek' => 'Penelitian',
                'judul_karya' => 'Hasil '.$role['role'],
                'file_hasil_cek' => $resultPath,
                'result_notification_read_at' => null,
                'status' => 'selesai',
                'tanggal_pengajuan' => now(),
            ]);
            $session = [
                'actor_role' => $role['role'],
                'actor_name' => ucfirst($role['role']).' Contoh',
                'actor_id' => $role['actor_id'],
                'actor_nim_nip' => $role['identity'],
                'portal_token' => 'test-portal-token-'.$role['role'],
            ];

            $this->withSession($session)->get(route('dashboard'))
                ->assertOk()
                ->assertSee('data-applicant-notification="'.$submissionId.'"', false);
            $this->withSession($session)
                ->post(route('pengecekan-saya.result-notifications.read-all'))
                ->assertRedirect();
            $this->assertNotNull(DB::table('form_pengajuan')
                ->where('id_pengajuan', $submissionId)
                ->value('result_notification_read_at'));
            $this->withSession($session)->get(route('dashboard'))
                ->assertOk()
                ->assertSee('data-applicant-notification="'.$submissionId.'"', false)
                ->assertSee('Sudah dibaca')
                ->assertSee('0 belum dibaca');
        }
    }

    public function test_submission_uses_saved_profile_data_and_archives_follow_proofs(): void
    {
        $response = $this->withSession([
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'actor_jurusan' => 'Program dari Portal',
            'portal_token' => 'test-portal-token',
        ])->post(route('pengajuan.store'), [
            'jenis_pengajuan' => 'skripsi',
            'judul_karya' => 'Studi Pengujian',
            'file_karya' => UploadedFile::fake()->createWithContent('artikel.pdf', '%PDF-1.4 sample'),
            'file_sk' => UploadedFile::fake()->createWithContent('sk.pdf', '%PDF-1.4 sample'),
        ]);

        $response->assertRedirect(route('dashboard'));

        $submission = DB::table('form_pengajuan')->first();
        $this->assertNotNull($submission);
        $this->assertSame('mahasiswa@example.test', $submission->email);
        $this->assertSame('081234567890', $submission->no_hp);
        $this->assertSame('Sistem Informasi', $submission->jurusan);
        $this->assertSame('mahasiswa', $submission->jenis_pengaju);
        $this->assertSame('Lainnya', $submission->tujuan_cek);
        $this->assertSame('skripsi', $submission->jenis_pengajuan);
        Storage::disk('local')->assertExists($submission->file_karya);
        Storage::disk('local')->assertExists($submission->file_sk);

        foreach (['ss_ig_perpus', 'ss_ig_cinta_pustaka', 'ss_tiktok_cinta_pustaka'] as $field) {
            $this->assertNotSame('profile-proofs/mahasiswa/identity/'.$field.'.png', $submission->{$field});
            Storage::disk('local')->assertExists($submission->{$field});
        }
    }

    public function test_proposal_can_be_submitted_without_a_sk_and_discards_an_unrelated_sk_upload(): void
    {
        $session = [
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ];
        $this->withSession($session)->post(route('pengajuan.store'), [
            'jenis_pengajuan' => 'proposal',
            'judul_karya' => 'Proposal Penelitian',
            'file_karya' => UploadedFile::fake()->createWithContent('proposal.pdf', '%PDF-1.4 sample'),
            'file_sk' => UploadedFile::fake()->createWithContent('sk-tidak-relevan.pdf', '%PDF-1.4 sample'),
        ])->assertRedirect(route('dashboard'));

        $submission = DB::table('form_pengajuan')->first();
        $this->assertNotNull($submission);
        $this->assertSame('proposal', $submission->jenis_pengajuan);
        $this->assertSame('menunggu', $submission->status);
        $this->assertNull($submission->file_sk);
        Storage::disk('local')->assertDirectoryEmpty('pengajuan/file_sk');
        Storage::disk('local')->assertExists($submission->file_karya);

        $this->withSession($session)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Menunggu')
            ->assertDontSee('Dikonfirmasi');
    }

    public function test_skripsi_requires_a_sk_document(): void
    {
        $this->withSession([
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ])->post(route('pengajuan.store'), [
            'jenis_pengajuan' => 'skripsi',
            'judul_karya' => 'Skripsi Penelitian',
            'file_karya' => UploadedFile::fake()->createWithContent('skripsi.pdf', '%PDF-1.4 sample'),
        ])->assertSessionHasErrors('file_sk');

        $this->assertSame(0, DB::table('form_pengajuan')->count());
    }

    public function test_doc_and_docx_uploads_keep_their_original_names_and_download_types(): void
    {
        $docxContents = $this->createDocxContents();
        $docContents = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 32);

        $this->withSession([
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ])->post(route('pengajuan.store'), [
            'jenis_pengajuan' => 'skripsi',
            'judul_karya' => 'Dokumen Word',
            'file_karya' => UploadedFile::fake()->createWithContent('Karya Penelitian.docx', $docxContents),
            'file_sk' => UploadedFile::fake()->createWithContent('SK Penelitian.doc', $docContents),
        ])->assertRedirect(route('dashboard'));

        $submission = DB::table('form_pengajuan')->first();
        $this->assertNotNull($submission);
        $this->assertStringEndsWith('/Karya Penelitian.docx', $submission->file_karya);
        $this->assertStringEndsWith('/SK Penelitian.doc', $submission->file_sk);
        Storage::disk('local')->assertExists($submission->file_karya);
        Storage::disk('local')->assertExists($submission->file_sk);

        $session = [
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ];
        $this->withSession($session)
            ->get(route('pengecekan-saya.file', [$submission->id_pengajuan, 'file_karya']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->assertHeader('Content-Disposition', 'attachment; filename=Skripsi_Mahasiswa_Contoh.docx');

        $this->withSession($session)
            ->get(route('pengecekan-saya.file', [$submission->id_pengajuan, 'file_sk']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/msword')
            ->assertHeader('Content-Disposition', 'attachment; filename=SK_Mahasiswa_Contoh.doc');
    }

    public function test_dashboard_uses_application_layout_and_shows_new_submission_modal(): void
    {
        $this->withSession([
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ])->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Selamat datang, Mahasiswa Contoh')
            ->assertSee('Dashboard', false)
            ->assertSee('Pengecekan Saya')
            ->assertSee('Ajukan Pengecekan')
            ->assertSee('Pengajuan Sekarang')
            ->assertSee('aria-label="Ciutkan menu navigasi"', false)
            ->assertSee('Proposal')
            ->assertSee('Skripsi')
            ->assertSee('dashboard-process-card', false)
            ->assertSee('dashboard-progress-card', false)
            ->assertSee('Pengajuan')
            ->assertSee('Proses Pengecekan')
            ->assertSee('Hasil Pengecekan')
            ->assertSee('Riwayat Pengajuan')
            ->assertSee('Panduan Penggunaan SILACEK')
            ->assertSee('id="submission-modal"', false)
            ->assertSee('name="judul_karya"', false)
            ->assertSee('name="jenis_pengajuan"', false)
            ->assertSee('name="file_karya"', false)
            ->assertSee('name="file_sk"', false)
            ->assertSee('Catatan:')
            ->assertSee('Dokumen yang diunggah mulai dari bagian bab 1. Tidak perlu menyertakan cover, daftar isi, kata pengantar, lembar pengesahan, daftar pustaka, maupun bagian lainnya di luar bab karya ilmiah.');
    }

    public function test_applicant_profile_dropdown_is_shared_across_dashboard_history_and_profile_pages(): void
    {
        $session = [
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ];

        foreach ([
            'dashboard',
            'pengecekan-saya.index',
            'profile.edit',
        ] as $routeName) {
            $this->withSession($session)->get(route($routeName))
                ->assertOk()
                ->assertSee('dashboard-layout', false)
                ->assertSee('dashboard-sidebar', false)
                ->assertSee('dashboard-header', false)
                ->assertSee('<details class="application-user-menu">', false)
                ->assertSee('<summary class="application-user" aria-label="Menu akun">', false)
                ->assertSee('class="user-chevron"', false)
                ->assertSee('Mahasiswa Contoh')
                ->assertSee('href="'.route('dashboard').'"', false)
                ->assertSee('href="'.route('pengecekan-saya.index').'"', false)
                ->assertSee('href="'.route('profile.edit').'"', false)
                ->assertSee('action="'.route('logout').'"', false)
                ->assertSee('name="_token"', false);
        }
    }

    public function test_dashboard_shows_all_submissions_in_descending_order_with_continuous_row_numbers(): void
    {
        $this->travelTo(Carbon::parse('2026-11-06 12:00:00'));

        $insertSubmission = function (string $title, string $date): void {
            DB::table('form_pengajuan')->insert([
                'nama_lengkap' => 'Mahasiswa Contoh',
                'nim_nip' => '20260101',
                'jurusan' => 'Sistem Informasi',
                'email' => 'mahasiswa@example.test',
                'jenis_pengaju' => 'mahasiswa',
                'no_hp' => '081234567890',
                'tujuan_cek' => 'Lainnya',
                'jenis_pengajuan' => 'proposal',
                'judul_karya' => $title,
                'file_karya' => 'pengajuan/karya.pdf',
                'ss_ig_perpus' => $title === 'Minggu berikutnya' ? 'proofs/instagram.png' : null,
                'status' => 'menunggu',
                'tanggal_pengajuan' => $date,
            ]);
        };

        $insertSubmission('Minggu sebelumnya', '2026-11-01 23:59:59');
        $insertSubmission('Batas Senin', '2026-11-02 00:00:00');
        $insertSubmission('Batas Minggu', '2026-11-08 23:59:59');
        foreach (range(4, 13) as $number) {
            $insertSubmission("Minggu berjalan {$number}", '2026-11-05 12:00:00');
        }
        $insertSubmission('Minggu berikutnya', '2026-11-09 00:00:00');

        $session = [
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ];

        $dashboard = $this->withSession($session)->get(route('dashboard'));
        $dashboard->assertOk()
            ->assertSee('Minggu sebelumnya')
            ->assertSee('Minggu berikutnya')
            ->assertDontSee('<th>No. Pengajuan</th>', false)
            ->assertSee('<div class="dashboard-table-wrap">', false)
            ->assertSee('File Karya Ilmiah')
            ->assertDontSee('Bukti Instagram Perpustakaan')
            ->assertSee('href="'.route('pengecekan-saya.index').'"', false)
            ->assertSee('data-submission-detail-open="submission-detail-14"', false)
            ->assertSee('id="submission-detail-14"', false)
            ->assertSee('Minggu berikutnya')
            ->assertViewHas('recentSubmissions', fn ($submissions): bool => $submissions->count() === 14
                && array_map(
                    fn ($submission): array => [(int) $submission->id_pengajuan, $submission->row_number],
                    $submissions->all()
                ) === array_map(fn (int $number): array => [$number, 15 - $number], range(14, 1)));

        $historyPage = $this->withSession($session)->get(route('pengecekan-saya.index', ['page' => 2]));
        $historyPage->assertOk()
            ->assertSee('Minggu sebelumnya')
            ->assertViewHas('submissions', fn ($submissions): bool => $submissions->total() === 14);
    }

    public function test_dashboard_loads_complete_history_for_each_applicant_role(): void
    {
        Schema::create('registrasi', function (Blueprint $table): void {
            $table->increments('id_registrasi');
            $table->string('nip');
            $table->string('status');
        });
        DB::table('registrasi')->insert([
            'id_registrasi' => 7,
            'nip' => '198001012020011001',
            'status' => 'disetujui',
        ]);
        $proofs = [
            'ss_ig_perpus' => 'profile-proofs/mahasiswa/identity/ss_ig_perpus.png',
            'ss_ig_cinta_pustaka' => 'profile-proofs/mahasiswa/identity/ss_ig_cinta_pustaka.png',
            'ss_tiktok_cinta_pustaka' => 'profile-proofs/mahasiswa/identity/ss_tiktok_cinta_pustaka.png',
        ];
        foreach (['dosen' => 'D-001', 'staff' => '198001012020011001'] as $role => $identity) {
            DB::table('applicant_profiles')->insert([
                'actor_role' => $role,
                'actor_identity' => $identity,
                'email' => 'pemohon@example.test',
                'no_hp' => '081234567890',
                'jurusan' => 'Unit Contoh',
                ...$proofs,
                'completed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $actors = [
            ['role' => 'mahasiswa', 'identity' => '20260101', 'actor_id' => null],
            ['role' => 'dosen', 'identity' => 'D-001', 'actor_id' => null],
            ['role' => 'staff', 'identity' => '198001012020011001', 'actor_id' => 7],
        ];

        foreach ($actors as $actor) {
            foreach (range(1, 11) as $number) {
                DB::table('form_pengajuan')->insert([
                    'id_registrasi' => $actor['actor_id'],
                    'nama_lengkap' => ucfirst($actor['role']).' Contoh',
                    'nim_nip' => $actor['identity'],
                    'jurusan' => 'Unit Contoh',
                    'email' => 'pemohon@example.test',
                    'jenis_pengaju' => $actor['role'],
                    'no_hp' => '081234567890',
                    'tujuan_cek' => 'Lainnya',
                    'jenis_pengajuan' => 'proposal',
                    'judul_karya' => 'Pengajuan '.$actor['role'].' '.$number,
                    'file_karya' => 'pengajuan/karya.pdf',
                    'status' => 'menunggu',
                    'tanggal_pengajuan' => '2020-01-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT).' 09:00:00',
                ]);
            }
        }

        foreach ($actors as $actor) {
            $session = [
                'actor_role' => $actor['role'],
                'actor_id' => $actor['actor_id'],
                'actor_name' => ucfirst($actor['role']).' Contoh',
                'actor_nim_nip' => $actor['identity'],
                'portal_token' => 'test-portal-token',
            ];
            if ($actor['actor_id'] !== null) {
                $session['actor_id'] = $actor['actor_id'];
            }
            $this->withSession($session)->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Pengajuan '.$actor['role'].' 1')
                ->assertSee('Pengajuan '.$actor['role'].' 11')
                ->assertViewHas('recentSubmissions', fn ($submissions): bool => $submissions->count() === 11
                    && $submissions->first()->judul_karya === 'Pengajuan '.$actor['role'].' 11'
                    && $submissions->first()->row_number === 1
                    && $submissions->last()->judul_karya === 'Pengajuan '.$actor['role'].' 1'
                    && $submissions->last()->row_number === 11);
        }
    }

    public function test_checking_page_lists_processing_and_completed_submissions_in_one_table(): void
    {
        Storage::disk('local')->put('results/completed.pdf', '%PDF-1.4 result');

        foreach ([
            [
                'judul_karya' => 'Pengajuan Diproses',
                'jenis_pengajuan' => 'proposal',
                'status' => 'diproses',
                'file_hasil_cek' => null,
            ],
            [
                'judul_karya' => 'Pengajuan Selesai',
                'jenis_pengajuan' => 'skripsi',
                'status' => 'selesai',
                'file_hasil_cek' => 'results/completed.pdf',
            ],
        ] as $submission) {
            DB::table('form_pengajuan')->insert([
                'nama_lengkap' => 'Mahasiswa Contoh',
                'nim_nip' => '20260101',
                'jurusan' => 'Sistem Informasi',
                'email' => 'mahasiswa@example.test',
                'jenis_pengaju' => 'mahasiswa',
                'no_hp' => '081234567890',
                'tujuan_cek' => 'Lainnya',
                'jenis_pengajuan' => $submission['jenis_pengajuan'],
                'judul_karya' => $submission['judul_karya'],
                'file_karya' => 'pengajuan/karya.pdf',
                'file_hasil_cek' => $submission['file_hasil_cek'],
                'status' => $submission['status'],
                'tanggal_pengajuan' => now(),
            ]);
        }

        foreach (range(3, 12) as $attempt) {
            DB::table('form_pengajuan')->insert([
                'nama_lengkap' => 'Mahasiswa Contoh',
                'nim_nip' => '20260101',
                'jurusan' => 'Sistem Informasi',
                'email' => 'mahasiswa@example.test',
                'jenis_pengaju' => 'mahasiswa',
                'no_hp' => '081234567890',
                'tujuan_cek' => 'Lainnya',
                'jenis_pengajuan' => 'proposal',
                'judul_karya' => "Pengajuan {$attempt}",
                'file_karya' => 'pengajuan/karya.pdf',
                'file_hasil_cek' => null,
                'status' => 'menunggu',
                'tanggal_pengajuan' => now()->addMinutes($attempt),
            ]);
        }

        $session = [
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ];

        $this->withSession($session)->get(route('pengecekan-saya.index'))
            ->assertOk()
            ->assertSee('Pengajuan Diproses')
            ->assertSee('Pengajuan Selesai')
            ->assertSee('Proposal')
            ->assertSee('Skripsi')
            ->assertSee('Diproses')
            ->assertSee('Selesai')
            ->assertSee('data-submission-detail-open="submission-detail-', false)
            ->assertSee('Data Pengaju')
            ->assertSee('Hasil Pengecekan')
            ->assertSee('Unduh Hasil')
            ->assertSee('<th scope="col">No.</th>', false)
            ->assertSee('<td data-label="No.">1</td>', false)
            ->assertSee('<td data-label="No.">10</td>', false)
            ->assertSeeInOrder([
                '<td data-label="No.">1</td>',
                '<td data-label="No.">2</td>',
                '<td data-label="No.">3</td>',
                '<td data-label="No.">4</td>',
                '<td data-label="No.">5</td>',
                '<td data-label="No.">6</td>',
                '<td data-label="No.">7</td>',
                '<td data-label="No.">8</td>',
                '<td data-label="No.">9</td>',
                '<td data-label="No.">10</td>',
            ], false)
            ->assertDontSee('<td data-label="No.">12</td>', false)
            ->assertDontSee('Bukti Instagram Perpustakaan')
            ->assertDontSee('Dokumen dan Persyaratan')
            ->assertDontSee('Riwayat Saya')
            ->assertDontSee('checking-progress', false)
            ->assertViewHas('submissions', fn ($submissions): bool => $submissions->count() === 10
                && $submissions->first()->id_pengajuan === 12
                && $submissions->last()->id_pengajuan === 3
                && array_map(
                    fn ($submission): int => (int) $submission->id_pengajuan,
                    $submissions->items()
                ) === range(12, 3));

        $secondPage = $this->withSession($session)->get(route('pengecekan-saya.index', ['page' => 2]));
        $secondPage->assertOk();
        $secondPage->assertSee('<td data-label="No.">11</td>', false);
        $secondPage->assertSee('<td data-label="No.">12</td>', false);
        $secondPage->assertDontSee('<td data-label="No.">10</td>', false);
        $secondPage->assertViewHas('submissions', fn ($submissions): bool => $submissions->currentPage() === 2
            && $submissions->count() === 2
            && $submissions->first()->id_pengajuan === 2
            && $submissions->last()->id_pengajuan === 1);

        $this->withSession($session)->get(route('riwayat-saya.index'))
            ->assertRedirect(route('pengecekan-saya.index'));
    }

    public function test_student_submission_details_show_category_specific_documents(): void
    {
        Storage::disk('local')->put('pengajuan/proposal.pdf', '%PDF-1.4 proposal');
        Storage::disk('local')->put('pengajuan/legacy-sk.pdf', '%PDF-1.4 legacy SK');
        Storage::disk('local')->put('pengajuan/skripsi.pdf', '%PDF-1.4 skripsi');
        Storage::disk('local')->put('pengajuan/sk.pdf', '%PDF-1.4 SK');

        $proposalId = DB::table('form_pengajuan')->insertGetId([
            'nama_lengkap' => 'Mahasiswa Contoh',
            'nim_nip' => '20260101',
            'email' => 'mahasiswa@example.test',
            'jenis_pengaju' => 'mahasiswa',
            'no_hp' => '081234567890',
            'tujuan_cek' => 'Lainnya',
            'jenis_pengajuan' => 'proposal',
            'judul_karya' => 'Proposal Lama',
            'file_karya' => 'pengajuan/proposal.pdf',
            'file_sk' => 'pengajuan/legacy-sk.pdf',
            'status' => 'menunggu',
            'tanggal_pengajuan' => now(),
        ]);
        $skripsiId = DB::table('form_pengajuan')->insertGetId([
            'nama_lengkap' => 'Mahasiswa Contoh',
            'nim_nip' => '20260101',
            'email' => 'mahasiswa@example.test',
            'jenis_pengaju' => 'mahasiswa',
            'no_hp' => '081234567890',
            'tujuan_cek' => 'Lainnya',
            'jenis_pengajuan' => 'skripsi',
            'judul_karya' => 'Skripsi Lama',
            'file_karya' => 'pengajuan/skripsi.pdf',
            'file_sk' => 'pengajuan/sk.pdf',
            'status' => 'menunggu',
            'tanggal_pengajuan' => now(),
        ]);

        $session = [
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ];

        $this->withSession($session)->get(route('pengecekan-saya.index', [
            'detail' => $proposalId,
            'search' => 'Proposal Lama',
        ]))
            ->assertOk()
            ->assertSee('id="submission-detail-'.$proposalId.'"', false)
            ->assertSee('Proposal')
            ->assertSee('Jenis Karya Ilmiah')
            ->assertSee('File Karya Ilmiah')
            ->assertDontSee('SK')
            ->assertDontSee(route('pengecekan-saya.file', [$proposalId, 'file_sk']));

        $this->withSession($session)->get(route('pengecekan-saya.index', [
            'detail' => $skripsiId,
            'search' => 'Skripsi Lama',
        ]))
            ->assertOk()
            ->assertSee('id="submission-detail-'.$skripsiId.'"', false)
            ->assertSee('Skripsi')
            ->assertSee('Jenis Karya Ilmiah')
            ->assertSee('File Karya Ilmiah')
            ->assertSee('SK')
            ->assertSee(route('pengecekan-saya.file', [$skripsiId, 'file_sk']));
    }

    public function test_dosen_and_staff_submissions_do_not_require_a_supporting_document(): void
    {
        Schema::create('registrasi', function (Blueprint $table): void {
            $table->increments('id_registrasi');
            $table->string('nip');
            $table->string('status');
        });
        DB::table('registrasi')->insert([
            'id_registrasi' => 7,
            'nip' => '198001012020011001',
            'status' => 'disetujui',
        ]);
        DB::table('applicant_profiles')->insert([
            'actor_role' => 'dosen',
            'actor_identity' => 'D-001',
            'nama_lengkap' => 'Dosen Contoh',
            'email' => 'dosen@example.test',
            'no_hp' => '081234567890',
            'jurusan' => \App\Services\ApplicantProfileService::DOSEN_INSTITUTION,
            'ss_ig_perpus' => 'profile-proofs/mahasiswa/identity/ss_ig_perpus.png',
            'ss_ig_cinta_pustaka' => 'profile-proofs/mahasiswa/identity/ss_ig_cinta_pustaka.png',
            'ss_tiktok_cinta_pustaka' => 'profile-proofs/mahasiswa/identity/ss_tiktok_cinta_pustaka.png',
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('applicant_profiles')->insert([
            'actor_role' => 'staff',
            'actor_identity' => '198001012020011001',
            'nama_lengkap' => 'Pegawai Contoh',
            'email' => 'pegawai@example.test',
            'no_hp' => '081234567890',
            'jurusan' => 'Unit Contoh',
            'ss_ig_perpus' => 'profile-proofs/mahasiswa/identity/ss_ig_perpus.png',
            'ss_ig_cinta_pustaka' => 'profile-proofs/mahasiswa/identity/ss_ig_cinta_pustaka.png',
            'ss_tiktok_cinta_pustaka' => 'profile-proofs/mahasiswa/identity/ss_tiktok_cinta_pustaka.png',
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $actors = [
            [
                'role' => 'dosen',
                'name' => 'Dosen Contoh',
                'identity' => 'D-001',
                'session' => [
                    'actor_role' => 'dosen',
                    'actor_name' => 'Dosen Contoh',
                    'actor_nim_nip' => 'D-001',
                    'portal_token' => 'test-portal-token',
                ],
            ],
            [
                'role' => 'staff',
                'name' => 'Pegawai Contoh',
                'identity' => '198001012020011001',
                'session' => [
                    'actor_role' => 'staff',
                    'actor_id' => 7,
                    'actor_name' => 'Pegawai Contoh',
                    'actor_nim_nip' => '198001012020011001',
                ],
            ],
        ];

        foreach ($actors as $actor) {
            $this->withSession($actor['session'])->get(route('dashboard'))
                ->assertOk()
                ->assertDontSee('name="jenis_pengajuan"', false)
                ->assertDontSee('Proposal')
                ->assertDontSee('Skripsi')
                ->assertDontSee('File Pendukung Penelitian')
                ->assertDontSee('name="file_sk"', false);

            $this->withSession($actor['session'])->post(route('pengajuan.store'), [
                'judul_karya' => 'Penelitian '.$actor['role'],
                'file_karya' => UploadedFile::fake()->createWithContent('karya.pdf', '%PDF-1.4 karya'),
            ])->assertRedirect(route('dashboard'))
                ->assertSessionHas('submission_id');

            $this->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Pengajuan berhasil dikirim dan sedang menunggu pengecekan.')
                ->assertSee('Menunggu')
                ->assertDontSee('Dikonfirmasi')
                ->assertDontSee(
                    'Pengajuan #'.str_pad((string) session('submission_id'), 3, '0', STR_PAD_LEFT)
                        .' berhasil dikirim dan sedang menunggu pengecekan.'
                );

            $submission = DB::table('form_pengajuan')
                ->where('jenis_pengaju', $actor['role'])
                ->first();
            $this->assertNotNull($submission);
            $this->assertNull($submission->jenis_pengajuan);
            $this->assertSame('menunggu', $submission->status);
            $this->assertNull($submission->file_sk);
            Storage::disk('local')->assertExists($submission->file_karya);

            $this->withSession($actor['session'])->get(route('pengecekan-saya.index'))
                ->assertOk()
                ->assertSee('File Karya Ilmiah')
                ->assertDontSee('File Pendukung Penelitian')
                ->assertDontSee(route('pengecekan-saya.file', [$submission->id_pengajuan, 'file_sk']));
        }
    }

    public function test_checking_table_uses_chronological_row_numbers_across_pages_without_changing_actions(): void
    {
        Storage::disk('local')->put('results/latest.pdf', '%PDF-1.4 result');

        foreach (range(1, 12) as $number) {
            DB::table('form_pengajuan')->insert([
                'nama_lengkap' => 'Mahasiswa Contoh',
                'nim_nip' => '20260101',
                'jurusan' => 'Sistem Informasi',
                'email' => 'mahasiswa@example.test',
                'jenis_pengaju' => 'mahasiswa',
                'no_hp' => '081234567890',
                'tujuan_cek' => 'Lainnya',
                'jenis_pengajuan' => 'proposal',
                'judul_karya' => "Pengajuan {$number}",
                'file_karya' => 'pengajuan/karya.pdf',
                'ss_ig_perpus' => $number === 1 ? 'proofs/instagram.png' : null,
                'file_hasil_cek' => $number === 1 ? 'results/latest.pdf' : null,
                'status' => $number === 1 ? 'selesai' : 'menunggu',
                'tanggal_pengajuan' => now()->subDays($number),
                'created_at' => now()->subDays($number - 1),
            ]);
        }

        $session = [
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ];

        $firstPage = $this->withSession($session)->get(route('pengecekan-saya.index'));
        $firstPage->assertOk()
            ->assertDontSee('<th scope="col">Jenis Pengajuan</th>', false)
            ->assertDontSee('<td data-label="Jenis Pengajuan">', false)
            ->assertSee('<td data-label="No.">1</td>', false)
            ->assertSee('<td data-label="No.">10</td>', false)
            ->assertSee('data-submission-detail-open="submission-detail-1"', false)
            ->assertDontSee('Bukti Instagram Perpustakaan')
            ->assertSee(route('pengecekan-saya.file', [1, 'file_hasil_cek']))
            ->assertViewHas('submissions', fn ($submissions): bool => $submissions->total() === 12
                && array_map(
                    fn ($submission): array => [(int) $submission->id_pengajuan, $submission->row_number],
                    $submissions->items()
                ) === array_map(fn (int $number): array => [$number, $number], range(1, 10)));

        $secondPage = $this->withSession($session)->get(route('pengecekan-saya.index', ['page' => 2]));
        $secondPage->assertOk()
            ->assertSee('<td data-label="No.">11</td>', false)
            ->assertSee('<td data-label="No.">12</td>', false)
            ->assertViewHas('submissions', fn ($submissions): bool => array_map(
                fn ($submission): array => [(int) $submission->id_pengajuan, $submission->row_number],
                $submissions->items()
            ) === [[11, 11], [12, 12]]);
    }

    public function test_applicant_can_filter_own_submissions_by_name_identity_title_date_and_status(): void
    {
        $submissions = [
            [
                'nama_lengkap' => 'Sari Pemohon',
                'nim_nip' => '20260101',
                'judul_karya' => 'Analisis Keamanan',
                'tanggal_pengajuan' => '2026-11-02 09:00:00',
                'status' => 'selesai',
            ],
            [
                'nama_lengkap' => 'Budi Pemohon',
                'nim_nip' => '20260101',
                'judul_karya' => 'Audit Data',
                'tanggal_pengajuan' => '2026-11-03 09:00:00',
                'status' => 'menunggu',
            ],
            [
                'nama_lengkap' => 'Pemohon Lain',
                'nim_nip' => '99999999',
                'judul_karya' => 'Analisis Keamanan',
                'tanggal_pengajuan' => '2026-11-02 09:00:00',
                'status' => 'selesai',
            ],
        ];
        foreach ($submissions as $submission) {
            DB::table('form_pengajuan')->insert([
                'nama_lengkap' => $submission['nama_lengkap'],
                'nim_nip' => $submission['nim_nip'],
                'jurusan' => 'Sistem Informasi',
                'email' => 'pemohon@example.test',
                'jenis_pengaju' => 'mahasiswa',
                'no_hp' => '081234567890',
                'tujuan_cek' => 'Lainnya',
                'jenis_pengajuan' => 'proposal',
                'judul_karya' => $submission['judul_karya'],
                'file_karya' => 'pengajuan/karya.pdf',
                'status' => $submission['status'],
                'tanggal_pengajuan' => $submission['tanggal_pengajuan'],
            ]);
        }

        $session = [
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Sari Pemohon',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ];
        foreach (['Sari Pemohon' => 1, '20260101' => 2, 'Analisis Keamanan' => 1] as $search => $expectedTotal) {
            $this->withSession($session)->get(route('pengecekan-saya.index', ['search' => $search]))
                ->assertOk()
                ->assertSee('value="'.$search.'"', false)
                ->assertViewHas('submissions', fn ($results): bool => $results->total() === $expectedTotal);
        }

        $response = $this->withSession($session)->get(route('pengecekan-saya.index', [
            'search' => 'Analisis Keamanan',
            'date' => '2026-11-02',
            'status' => 'selesai',
        ]));
        $response->assertOk()
            ->assertSee('Sari Pemohon')
            ->assertDontSee('Pemohon Lain')
            ->assertDontSee('Budi Pemohon')
            ->assertSee('value="2026-11-02"', false)
            ->assertSee('value="selesai" selected', false)
            ->assertViewHas('submissions', fn ($results): bool => $results->total() === 1
                && $results->first()->nama_lengkap === 'Sari Pemohon'
                && $results->first()->row_number === 1);
    }

    public function test_profile_shows_saved_proofs_and_serves_the_owners_image_for_preview_and_download(): void
    {
        $session = [
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ];

        $this->withSession($session)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Informasi Akun')
            ->assertSee('Bukti Mengikuti Akun Resmi')
            ->assertSee('Instagram Perpustakaan')
            ->assertSee('Instagram Cinta Pustaka')
            ->assertSee('TikTok Cinta Pustaka')
            ->assertSee('Lihat Bukti')
            ->assertDontSee('ss_ig_perpus.png');

        $this->withSession($session)->get(route('profile.proof', ['proof' => 'ss_ig_perpus']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline; filename=ss_ig_perpus.png');

        $this->withSession($session)->get(route('profile.proof', [
            'proof' => 'ss_ig_perpus',
            'mode' => 'download',
        ]))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=ss_ig_perpus.png');
    }

    public function test_profile_proof_endpoint_serves_the_authenticated_applicants_saved_file(): void
    {
        $proofPaths = [];
        foreach (['ss_ig_perpus', 'ss_ig_cinta_pustaka', 'ss_tiktok_cinta_pustaka'] as $field) {
            $path = "profile-proofs/mahasiswa/other/other_{$field}.png";
            Storage::disk('local')->put($path, 'private proof');
            $proofPaths[$field] = $path;
        }

        DB::table('applicant_profiles')->insert([
            'actor_role' => 'mahasiswa',
            'actor_identity' => '20269999',
            'email' => 'other@example.test',
            'no_hp' => '081234567891',
            'jurusan' => 'Informatika',
            ...$proofPaths,
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->withSession([
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ])->get(route('profile.proof', ['proof' => 'ss_ig_perpus']))
            ->assertOk();

        $response->assertHeader('Content-Disposition', 'inline; filename=ss_ig_perpus.png');
    }

    public function test_applicant_cannot_submit_another_request_while_one_is_pending(): void
    {
        DB::table('form_pengajuan')->insert([
            'nama_lengkap' => 'Mahasiswa Contoh',
            'nim_nip' => '20260101',
            'jurusan' => 'Sistem Informasi',
            'email' => 'mahasiswa@example.test',
            'jenis_pengaju' => 'mahasiswa',
            'no_hp' => '081234567890',
            'tujuan_cek' => 'Lainnya',
            'judul_karya' => 'Pengajuan Aktif',
            'file_karya' => 'pengajuan/karya.pdf',
            'status' => 'menunggu',
            'tanggal_pengajuan' => now(),
        ]);

        $session = [
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ];

        $this->withSession($session)->get(route('dashboard'))
            ->assertSee('Pengajuan diproses')
            ->assertSee('disabled', false)
            ->assertDontSee('data-dashboard-modal-open', false);

        $this->withSession($session)->post(route('pengajuan.store'), [
            'jenis_pengajuan' => 'skripsi',
            'judul_karya' => 'Pengajuan Kedua',
            'file_karya' => UploadedFile::fake()->createWithContent('artikel.pdf', '%PDF-1.4 sample'),
            'file_sk' => UploadedFile::fake()->createWithContent('sk.pdf', '%PDF-1.4 sample'),
        ])->assertSessionHasErrors('submission');

        $this->assertSame(1, DB::table('form_pengajuan')->count());
    }

    public function test_completed_status_without_a_result_does_not_unlock_submission(): void
    {
        DB::table('form_pengajuan')->insert([
            'nama_lengkap' => 'Mahasiswa Contoh',
            'nim_nip' => '20260101',
            'jurusan' => 'Sistem Informasi',
            'email' => 'mahasiswa@example.test',
            'jenis_pengaju' => 'mahasiswa',
            'no_hp' => '081234567890',
            'tujuan_cek' => 'Lainnya',
            'judul_karya' => 'Hasil Belum Diunggah',
            'file_karya' => 'pengajuan/karya.pdf',
            'status' => 'selesai',
            'tanggal_pengajuan' => now(),
        ]);

        $this->withSession([
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ])->post(route('pengajuan.store'), [
            'jenis_pengajuan' => 'skripsi',
            'judul_karya' => 'Pengajuan Berikutnya',
            'file_karya' => UploadedFile::fake()->createWithContent('artikel.pdf', '%PDF-1.4 sample'),
            'file_sk' => UploadedFile::fake()->createWithContent('sk.pdf', '%PDF-1.4 sample'),
        ])->assertSessionHasErrors('submission');

        $this->assertSame(1, DB::table('form_pengajuan')->count());
    }

    public function test_applicant_can_submit_again_after_result_becomes_available(): void
    {
        DB::table('form_pengajuan')->insert([
            'nama_lengkap' => 'Mahasiswa Contoh',
            'nim_nip' => '20260101',
            'jurusan' => 'Sistem Informasi',
            'email' => 'mahasiswa@example.test',
            'jenis_pengaju' => 'mahasiswa',
            'no_hp' => '081234567890',
            'tujuan_cek' => 'Lainnya',
            'judul_karya' => 'Pengajuan Selesai',
            'file_karya' => 'pengajuan/karya.pdf',
            'file_hasil_cek' => 'hasil/hasil.pdf',
            'status' => 'selesai',
            'tanggal_pengajuan' => now()->subDay(),
        ]);

        $this->withSession([
            'actor_role' => 'mahasiswa',
            'actor_name' => 'Mahasiswa Contoh',
            'actor_nim_nip' => '20260101',
            'portal_token' => 'test-portal-token',
        ])->post(route('pengajuan.store'), [
            'jenis_pengajuan' => 'skripsi',
            'judul_karya' => 'Pengajuan Berikutnya',
            'file_karya' => UploadedFile::fake()->createWithContent('artikel.pdf', '%PDF-1.4 sample'),
            'file_sk' => UploadedFile::fake()->createWithContent('sk.pdf', '%PDF-1.4 sample'),
        ])->assertRedirect(route('dashboard'));

        $this->assertSame(2, DB::table('form_pengajuan')->count());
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
