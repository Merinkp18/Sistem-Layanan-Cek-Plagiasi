<?php

namespace Tests\Feature;

use App\Services\AdminReportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminReportsTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_admin_can_preview_and_download_weekly_excel_report_across_month_boundary(): void
    {
        Carbon::setTestNow('2026-10-28 12:00:00');
        Schema::create('form_pengajuan', function (Blueprint $table): void {
            $table->increments('id_pengajuan');
            $table->string('nama_lengkap');
            $table->string('nim_nip');
            $table->string('judul_karya');
            $table->string('jenis_pengaju');
            $table->string('status');
            $table->dateTime('tanggal_pengajuan');
            $table->dateTime('hasil_email_sent_at')->nullable();
            $table->string('jenis_pengajuan')->nullable();
        });
        Schema::create('admin_report_downloads', function (Blueprint $table): void {
            $table->id();
            $table->string('report_type', 20);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->string('created_by', 150);
            $table->timestamps();
        });
        Schema::create('registrasi', function (Blueprint $table): void {
            $table->increments('id_registrasi');
            $table->string('status');
        });
        DB::table('registrasi')->insert(['status' => 'menunggu']);

        DB::table('form_pengajuan')->insert([
            [
                'nama_lengkap' => 'Ayu Pemohon',
                'nim_nip' => '123456789',
                'judul_karya' => 'Analisis Perpustakaan',
                'jenis_pengaju' => 'mahasiswa',
                'status' => 'selesai',
                'tanggal_pengajuan' => '2026-10-27 09:00:00',
                'hasil_email_sent_at' => '2026-10-28 10:30:00',
                'jenis_pengajuan' => 'proposal',
            ],
            [
                'nama_lengkap' => 'Budi Pemohon',
                'nim_nip' => '987654321',
                'judul_karya' => 'Kajian Pendidikan',
                'jenis_pengaju' => 'dosen',
                'status' => 'diproses',
                'tanggal_pengajuan' => '2026-10-28 09:00:00',
                'hasil_email_sent_at' => null,
                'jenis_pengajuan' => 'skripsi',
            ],
            [
                'nama_lengkap' => 'Pemohon Lama',
                'nim_nip' => '112233445',
                'judul_karya' => 'Data di luar periode',
                'jenis_pengaju' => 'mahasiswa',
                'status' => 'ditolak',
                'tanggal_pengajuan' => '2026-10-19 09:00:00',
                'hasil_email_sent_at' => null,
                'jenis_pengajuan' => 'proposal',
            ],
            [
                'nama_lengkap' => 'Citra Pemohon',
                'nim_nip' => '887766554',
                'judul_karya' => 'Studi Lintas Bulan',
                'jenis_pengaju' => 'staff',
                'status' => 'menunggu',
                'tanggal_pengajuan' => '2026-11-01 23:59:00',
                'hasil_email_sent_at' => null,
                'jenis_pengajuan' => 'skripsi',
            ],
            [
                'nama_lengkap' => 'Di Luar Minggu',
                'nim_nip' => '556677889',
                'judul_karya' => 'Di Luar Minggu Terpilih',
                'jenis_pengaju' => 'mahasiswa',
                'status' => 'ditolak',
                'tanggal_pengajuan' => '2026-11-02 00:00:00',
                'hasil_email_sent_at' => null,
                'jenis_pengajuan' => 'proposal',
            ],
        ]);

        $response = $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.reports.download'), [
            'report_type' => 'weekly',
            'year' => 2026,
            'month' => 10,
            'week_start' => '2026-10-26',
            'format' => 'xlsx',
        ]);

        $response->assertOk()->assertDownload('Laporan_Mingguan_2026-10-26.xlsx');
        $workbookPath = $response->baseResponse->getFile()->getPathname();
        $archive = new \ZipArchive;
        $this->assertSame(true, $archive->open($workbookPath));
        $worksheet = $archive->getFromName('xl/worksheets/sheet1.xml');
        $archive->close();

        $this->assertIsString($worksheet);
        $this->assertStringContainsString('Total Pengajuan', $worksheet);
        $this->assertStringContainsString('Dokumen Sedang Diverifikasi', $worksheet);
        $this->assertStringNotContainsString('Jenis Karya Ilmiah', $worksheet);
        $this->assertStringNotContainsString('Nomor Pengajuan', $worksheet);
        $this->assertStringNotContainsString('Tanggal Notifikasi Hasil', $worksheet);
        $this->assertStringContainsString('Tanggal Pengiriman Hasil', $worksheet);
        $this->assertStringContainsString('<c r="A17"><v>1</v></c>', $worksheet);
        $this->assertStringContainsString('Ayu Pemohon', $worksheet);
        $this->assertStringContainsString('Citra Pemohon', $worksheet);
        $this->assertStringContainsString('28-10-2026 10:30', $worksheet);
        $this->assertStringContainsString('<c r="B7"><v>3</v></c>', $worksheet);
        $this->assertStringNotContainsString('Pemohon Lama', $worksheet);
        $this->assertStringNotContainsString('Di Luar Minggu', $worksheet);
        $this->assertLessThan(
            strpos($worksheet, 'Budi Pemohon'),
            strpos($worksheet, 'Citra Pemohon')
        );
        $this->assertLessThan(
            strpos($worksheet, 'Ayu Pemohon'),
            strpos($worksheet, 'Budi Pemohon')
        );
        $this->assertSame(1, DB::table('admin_report_downloads')->count());
        $this->assertSame('2026-10-26', DB::table('admin_report_downloads')->value('period_start'));
        $this->assertSame('2026-11-01', DB::table('admin_report_downloads')->value('period_end'));

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->get(route('admin.reports.index', [
            'report_type' => 'weekly',
            'year' => 2026,
            'month' => 10,
            'week_start' => '2026-10-26',
        ]))
            ->assertOk()
            ->assertSee('aria-label="Breadcrumb"', false)
            ->assertSee('Ruang admin')
            ->assertSee('Laporan')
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
            ->assertSee('Daftar Laporan')
            ->assertSee('Mingguan')
            ->assertSee('Admin SILACEK')
            ->assertSee('Citra Pemohon')
            ->assertSee('Laporan Mingguan')
            ->assertSee('Triwulan', false)
            ->assertSee('Unduh PDF')
            ->assertSee('Unduh Excel')
            ->assertSee('Total Pengajuan')
            ->assertSee('01 November 2026')
            ->assertDontSee('<th>Nomor Pengajuan</th>', false)
            ->assertDontSee('<th>Jenis Karya Ilmiah</th>', false)
            ->assertSee('<th>Tanggal Pengiriman Hasil</th>', false)
            ->assertDontSee('Tanggal Notifikasi Hasil')
            ->assertViewHas('previewRows', fn ($rows): bool => $rows->count() === 3
                && $rows->first()->id_pengajuan === 4
                && $rows->last()->id_pengajuan === 1);

        if (is_file($workbookPath)) {
            $this->assertTrue(unlink($workbookPath));
        }
    }

    public function test_non_admin_cannot_download_a_report(): void
    {
        $this->withSession(['actor_role' => 'mahasiswa'])
            ->post(route('admin.reports.download'), ['report_type' => 'summary'])
            ->assertRedirect();
    }

    public function test_admin_can_download_a_pdf_report_for_a_selected_annual_summary(): void
    {
        Carbon::setTestNow('2026-10-28 12:00:00');
        $this->createReportTables();
        $this->insertReportSubmission('Pemohon 2025', '2025-12-31 23:59:00', 'selesai');
        $this->insertReportSubmission('Pemohon 2026', '2026-01-01 00:00:00', 'diproses');

        $response = $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.reports.download'), [
            'report_type' => 'summary',
            'year' => 2026,
            'format' => 'pdf',
        ]);

        $response->assertSessionHasNoErrors()->assertOk();
        $pdfContents = $response->streamedContent();
        $this->assertStringStartsWith('%PDF-', $pdfContents);
        $this->assertStringContainsString('Laporan_Ringkasan_Tahunan_2026-01-01.pdf', $response->headers->get('content-disposition'));
        $this->assertSame('2026-01-01', DB::table('admin_report_downloads')->value('period_start'));
        $this->assertSame('2026-12-31', DB::table('admin_report_downloads')->value('period_end'));
        $this->assertStringContainsString('Pemohon 2026', $pdfContents);
        $this->assertStringNotContainsString('Pemohon 2025', $pdfContents);
        $this->assertStringNotContainsString('Jenis Karya', $pdfContents);
        $this->assertStringContainsString('Tgl. Pengiriman Hasil', $pdfContents);
        $this->assertStringNotContainsString('Tgl. Notifikasi Hasil', $pdfContents);
    }

    public function test_admin_can_download_a_monthly_pdf_without_work_type_and_with_result_sent_date(): void
    {
        Carbon::setTestNow('2026-10-28 12:00:00');
        $this->createReportTables();
        $this->insertReportSubmission('Pemohon Oktober', '2026-10-15 09:00:00', 'selesai');
        DB::table('form_pengajuan')->where('nama_lengkap', 'Pemohon Oktober')->update([
            'hasil_email_sent_at' => '2026-10-20 14:25:00',
        ]);

        $response = $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.reports.download'), [
            'report_type' => 'monthly',
            'year' => 2026,
            'quarter' => 4,
            'format' => 'pdf',
        ]);

        $response->assertSessionHasNoErrors()->assertOk();
        $pdfContents = $response->streamedContent();
        $this->assertStringContainsString('Pemohon Oktober', $pdfContents);
        $this->assertStringNotContainsString('Jenis Karya', $pdfContents);
        $this->assertStringContainsString('Tgl. Pengiriman Hasil', $pdfContents);
        $this->assertStringNotContainsString('Tgl. Notifikasi Hasil', $pdfContents);
        $this->assertStringContainsString('20 Okt 2026, 14:25', $pdfContents);
    }

    public function test_week_ranges_and_quarter_periods_use_calendar_boundaries(): void
    {
        Carbon::setTestNow('2026-10-28 12:00:00');
        $this->createReportTables();
        $service = app(AdminReportService::class);

        $weeks = $service->weeksForMonth(2026, 10);
        $this->assertSame('2026-09-28', $weeks[0]['start']);
        $this->assertSame('2026-10-04', $weeks[0]['end']);
        $this->assertSame('2026-10-26', $weeks[4]['start']);
        $this->assertSame('2026-11-01', $weeks[4]['end']);

        $januaryWeeks = $service->weeksForMonth(2026, 1);
        $this->assertSame('2025-12-29', $januaryWeeks[0]['start']);
        $this->assertSame('2026-01-04', $januaryWeeks[0]['end']);

        foreach ([1 => ['2026-01-01', '2026-03-31'], 2 => ['2026-04-01', '2026-06-30'], 3 => ['2026-07-01', '2026-09-30'], 4 => ['2026-10-01', '2026-12-31']] as $quarter => [$start, $end]) {
            $period = $service->period('monthly', ['year' => 2026, 'quarter' => $quarter]);
            $this->assertSame($start, $period['start']->toDateString());
            $this->assertSame($end, $period['end']->toDateString());
        }
    }

    private function createReportTables(): void
    {
        Schema::create('form_pengajuan', function (Blueprint $table): void {
            $table->increments('id_pengajuan');
            $table->string('nama_lengkap');
            $table->string('nim_nip');
            $table->string('judul_karya');
            $table->string('jenis_pengaju');
            $table->string('status');
            $table->dateTime('tanggal_pengajuan');
            $table->dateTime('hasil_email_sent_at')->nullable();
            $table->string('jenis_pengajuan')->nullable();
        });
        Schema::create('admin_report_downloads', function (Blueprint $table): void {
            $table->id();
            $table->string('report_type', 20);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->string('created_by', 150);
            $table->timestamps();
        });
        Schema::create('registrasi', function (Blueprint $table): void {
            $table->increments('id_registrasi');
            $table->string('status');
        });
    }

    private function insertReportSubmission(string $name, string $date, string $status): void
    {
        DB::table('form_pengajuan')->insert([
            'nama_lengkap' => $name,
            'nim_nip' => '123456789',
            'judul_karya' => 'Karya '.$name,
            'jenis_pengaju' => 'mahasiswa',
            'status' => $status,
            'tanggal_pengajuan' => $date,
            'hasil_email_sent_at' => null,
            'jenis_pengajuan' => 'proposal',
        ]);
    }
}
