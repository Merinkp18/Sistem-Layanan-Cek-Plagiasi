<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminResultArchiveTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('form_pengajuan', function (Blueprint $table): void {
            $table->increments('id_pengajuan');
            $table->string('nama_lengkap');
            $table->string('nim_nip');
            $table->string('email')->nullable();
            $table->string('no_hp')->nullable();
            $table->string('jurusan')->nullable();
            $table->string('judul_karya');
            $table->string('tujuan_cek')->nullable();
            $table->string('jenis_pengajuan', 20)->nullable();
            $table->string('jenis_pengaju');
            $table->string('status');
            $table->string('file_karya')->nullable();
            $table->string('file_sk')->nullable();
            $table->string('ss_ig_perpus')->nullable();
            $table->string('ss_ig_cinta_pustaka')->nullable();
            $table->string('ss_tiktok_cinta_pustaka')->nullable();
            $table->string('file_hasil_cek')->nullable();
            $table->dateTime('tanggal_pengajuan');
        });
        Schema::create('registrasi', function (Blueprint $table): void {
            $table->increments('id_registrasi');
            $table->string('status');
        });
        DB::table('registrasi')->insert(['status' => 'menunggu']);

        Storage::fake('local');
        Storage::disk('local')->put('hasil/tersedia.pdf', '%PDF-1.4 hasil pengecekan');
        Storage::disk('local')->put('pengajuan/karya.pdf', '%PDF-1.4 karya ilmiah');
        $this->insertSubmission('selesai', 'hasil/tersedia.pdf', 'Rina Agustina', 'Analisis Data');
        DB::table('form_pengajuan')->where('id_pengajuan', 1)->update([
            'email' => 'rina@example.test',
            'no_hp' => '08123456789',
            'jurusan' => 'Informatika',
            'tujuan_cek' => 'Skripsi',
            'jenis_pengajuan' => 'proposal',
            'file_karya' => 'pengajuan/karya.pdf',
        ]);
        $this->insertSubmission('selesai', null, 'Pemohon Tanpa Hasil', 'Karya Tanpa Hasil');
        $this->insertSubmission('diproses', 'hasil/tersedia.pdf', 'Pemohon Diproses', 'Karya Diproses');
        $this->insertSubmission('ditolak', 'hasil/tersedia.pdf', 'Pemohon Ditolak', 'Karya Ditolak');
        $this->insertSubmission('selesai', 'hasil/tidak-tersedia.pdf', 'Pemohon File Hilang', 'Karya File Hilang');
    }

    public function test_admin_sees_only_completed_submissions_with_existing_result_files(): void
    {
        $this->asAdmin()->get(route('admin.results.index'))
            ->assertOk()
            ->assertSee('aria-label="Breadcrumb"', false)
            ->assertSee('Ruang admin')
            ->assertSee('Arsip Hasil')
            ->assertSee('admin-nav-count">1', false)
            ->assertSee('Arsip Hasil Pengecekan')
            ->assertSee('<th scope="col">No.</th>', false)
            ->assertDontSee('<th scope="col">Jenis Pengajuan</th>', false)
            ->assertSee('Rina Agustina')
            ->assertSee('Analisis Data')
            ->assertSee('Pengajuan 1')
            ->assertSee('<td>1</td>', false)
            ->assertDontSee('<td>#SC-', false)
            ->assertSee('data-admin-result-detail-open="admin-result-detail-1"', false)
            ->assertSee('data-admin-result-detail-modal', false)
            ->assertSee('Informasi Pengaju')
            ->assertSee('Status Pengajuan')
            ->assertSee('rina@example.test')
            ->assertSee('Karya Ilmiah')
            ->assertSee('Proposal')
            ->assertDontSee('href="'.route('admin.submissions.show', 1).'"', false)
            ->assertSee(route('admin.submissions.file', [1, 'file_hasil_cek', 'preview']), false)
            ->assertSee(route('admin.submissions.file', [1, 'file_karya', 'preview']), false)
            ->assertDontSee('Pemohon Tanpa Hasil')
            ->assertDontSee('Pemohon Diproses')
            ->assertDontSee('Pemohon Ditolak')
            ->assertDontSee('Pemohon File Hilang')
            ->assertViewHas('submissions', fn ($submissions): bool => $submissions->total() === 1);

        $this->asAdmin()
            ->get(route('admin.submissions.file', [1, 'file_hasil_cek', 'preview']))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="Dokumen Hasil Pengecekan Mahasiswa.pdf"');

        $this->asAdmin()
            ->get(route('admin.submissions.file', [1, 'file_hasil_cek']))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="Dokumen Hasil Pengecekan Mahasiswa.pdf"');

        $this->assertSame(
            '%PDF-1.4 hasil pengecekan',
            Storage::disk('local')->get('hasil/tersedia.pdf')
        );
    }

    public function test_archive_search_matches_submission_number_name_and_title(): void
    {
        $this->asAdmin()->get(route('admin.results.index', ['search' => 'SC-001']))
            ->assertOk()
            ->assertSee('Rina Agustina')
            ->assertViewHas('submissions', fn ($submissions): bool => $submissions->total() === 1);

        $this->asAdmin()->get(route('admin.results.index', ['search' => 'Agustina']))
            ->assertOk()
            ->assertSee('Analisis Data')
            ->assertDontSee('Pemohon Tanpa Hasil');

        $this->asAdmin()->get(route('admin.results.index', ['search' => 'Analisis Data']))
            ->assertOk()
            ->assertSee('Rina Agustina');

        $this->asAdmin()->get(route('admin.results.index', ['search' => 'tidak-ada']))
            ->assertOk()
            ->assertSee('Arsip tidak ditemukan');
    }

    public function test_archive_lists_results_by_descending_submission_number(): void
    {
        DB::table('form_pengajuan')->where('id_pengajuan', 5)->update([
            'status' => 'selesai',
            'file_hasil_cek' => 'hasil/tersedia.pdf',
        ]);

        $this->asAdmin()->get(route('admin.results.index'))
            ->assertOk()
            ->assertDontSee('<th scope="col">Nomor Pengajuan</th>', false)
            ->assertDontSee('<td>5</td>', false)
            ->assertSeeInOrder([
                '<td>1</td>',
                '<td>2</td>',
            ], false)
            ->assertViewHas('submissions', fn ($submissions): bool => $submissions->count() === 2
                && $submissions->first()->id_pengajuan === 5
                && $submissions->last()->id_pengajuan === 1
                && array_map(
                    fn ($submission): int => $submission->row_number,
                    $submissions->items()
                ) === [1, 2]);
    }

    public function test_archive_row_numbers_continue_across_pages(): void
    {
        DB::table('form_pengajuan')->where('id_pengajuan', 5)->update([
            'status' => 'selesai',
            'file_hasil_cek' => 'hasil/tersedia.pdf',
        ]);
        foreach (range(6, 16) as $number) {
            $this->insertSubmission('selesai', 'hasil/tersedia.pdf', "Pemohon {$number}", "Karya {$number}");
        }

        $this->asAdmin()->get(route('admin.results.index'))
            ->assertOk()
            ->assertViewHas('submissions', fn ($submissions): bool => $submissions->total() === 13
                && array_map(fn ($submission): int => $submission->row_number, $submissions->items()) === range(1, 10));

        $this->asAdmin()->get(route('admin.results.index', ['page' => 2]))
            ->assertOk()
            ->assertDontSee('<th scope="col">Nomor Pengajuan</th>', false)
            ->assertDontSee('<td>6</td>', false)
            ->assertSee('<td>11</td>', false)
            ->assertSee('<td>12</td>', false)
            ->assertSee('<td>13</td>', false)
            ->assertViewHas('submissions', fn ($submissions): bool => $submissions->currentPage() === 2
                && array_map(fn ($submission): int => $submission->row_number, $submissions->items()) === [11, 12, 13]
                && array_map(fn ($submission): int => (int) $submission->id_pengajuan, $submissions->items()) === [6, 5, 1]);
    }

    private function insertSubmission(string $status, ?string $resultPath, string $name, string $title): void
    {
        DB::table('form_pengajuan')->insert([
            'nama_lengkap' => $name,
            'nim_nip' => '123456789',
            'judul_karya' => $title,
            'jenis_pengaju' => 'mahasiswa',
            'status' => $status,
            'file_hasil_cek' => $resultPath,
            'tanggal_pengajuan' => '2026-10-25 09:00:00',
        ]);
    }

    private function asAdmin()
    {
        return $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin',
        ]);
    }
}
