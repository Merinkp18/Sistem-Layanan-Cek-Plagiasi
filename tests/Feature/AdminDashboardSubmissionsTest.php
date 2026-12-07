<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Pagination\Paginator;
use Tests\TestCase;

class AdminDashboardSubmissionsTest extends TestCase
{
    public function test_admin_submission_tables_number_rows_across_pages_without_using_ids_as_display_numbers(): void
    {
        Schema::create('form_pengajuan', function (Blueprint $table): void {
            $table->increments('id_pengajuan');
            $table->string('nama_lengkap');
            $table->string('nim_nip');
            $table->string('judul_karya');
            $table->string('jenis_pengaju');
            $table->string('tujuan_cek');
            $table->string('jenis_pengajuan', 20)->nullable();
            $table->string('status');
            $table->dateTime('tanggal_pengajuan');
        });
        Schema::create('registrasi', function (Blueprint $table): void {
            $table->increments('id_registrasi');
            $table->string('status');
        });

        foreach (range(1, 12) as $number) {
            DB::table('form_pengajuan')->insert([
                'nama_lengkap' => "Pemohon {$number}",
                'nim_nip' => '123456789',
                'judul_karya' => "Karya pengajuan {$number}",
                'jenis_pengaju' => 'mahasiswa',
                'tujuan_cek' => 'Skripsi',
                'jenis_pengajuan' => 'skripsi',
                'status' => 'menunggu',
                'tanggal_pengajuan' => '2026-11-01 09:00:00',
            ]);
        }

        $session = [
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin',
        ];
        $this->withSession($session)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('<th scope="col">No.</th>', false)
            ->assertDontSee('<th scope="col">Nomor Pengajuan</th>', false)
            ->assertDontSee('<td>12</td>', false)
            ->assertViewHas('latestSubmissions', fn ($submissions): bool => array_map(
                fn ($submission): array => [(int) $submission->id_pengajuan, $submission->row_number],
                $submissions->items()
            ) === array_map(fn (int $number): array => [$number, 13 - $number], range(12, 3)));

        $this->withSession($session)->get(route('dashboard', ['page' => 2]))
            ->assertOk()
            ->assertViewHas('latestSubmissions', fn ($submissions): bool => array_map(
                fn ($submission): array => [(int) $submission->id_pengajuan, $submission->row_number],
                $submissions->items()
            ) === [[2, 11], [1, 12]]);

        $this->withSession($session)->get(route('admin.submissions.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('<th scope="col">No.</th>', false)
            ->assertDontSee('<th scope="col">No. antrean</th>', false)
            ->assertDontSee('<td>2</td>', false)
            ->assertViewHas('submissions', fn ($submissions): bool => array_map(
                fn ($submission): array => [(int) $submission->id_pengajuan, $submission->row_number],
                $submissions->items()
            ) === [[2, 11], [1, 12]]);
    }

    public function test_admin_can_see_saved_submissions_older_than_the_dashboard_period(): void
    {
        Schema::create('form_pengajuan', function (Blueprint $table): void {
            $table->increments('id_pengajuan');
            $table->string('nama_lengkap');
            $table->string('nim_nip');
            $table->string('judul_karya');
            $table->string('jenis_pengaju');
            $table->string('tujuan_cek');
            $table->string('jenis_pengajuan', 20)->nullable();
            $table->string('status');
            $table->dateTime('tanggal_pengajuan');
        });

        Schema::create('registrasi', function (Blueprint $table): void {
            $table->increments('id_registrasi');
            $table->string('status');
        });

        foreach (range(1, 4) as $attempt) {
            DB::table('form_pengajuan')->insert([
                'nama_lengkap' => "Pemohon {$attempt}",
                'nim_nip' => '123456789',
                'judul_karya' => "Karya pengajuan {$attempt}",
                'jenis_pengaju' => 'mahasiswa',
                'tujuan_cek' => 'Skripsi',
                'jenis_pengajuan' => 'skripsi',
                'status' => 'menunggu',
                'tanggal_pengajuan' => '2020-01-01 09:00:00',
            ]);
        }

        Paginator::currentPathResolver(fn (): string => '/dashboard');

        $response = $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin',
        ])->get(route('dashboard'));

        $response
            ->assertOk()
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
            ->assertHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private')
            ->assertHeader('Pragma', 'no-cache')
            ->assertSee('<td>4</td>', false)
            ->assertSee('<th scope="col">No.</th>', false)
            ->assertDontSee('<th scope="col">Jenis karya</th>', false)
            ->assertDontSee('<td>#SC-', false)
            ->assertSee('aria-label="Breadcrumb"', false)
            ->assertSee('Ruang admin')
            ->assertSee('admin-nav-count">0', false)
            ->assertSee('Refresh')
            ->assertSee('aria-label="Refresh dashboard"', false)
            ->assertSee('Pemohon 4')
            ->assertSee('Daftar Pengajuan')
            ->assertSee('Lihat semua pengajuan')
            ->assertSee(route('admin.submissions.index'), false)
            ->assertSee(route('admin.submissions.show', 4), false)
            ->assertDontSee('Tanggal mulai')
            ->assertDontSee('Tanggal akhir')
            ->assertSee('Tren pengajuan')
            ->assertSee('Pengajuan menurut role')
            ->assertSee('7 hari terakhir')
            ->assertViewHas('totalSubmissions', 4)
            ->assertViewHas('latestSubmissions', fn ($submissions): bool => array_map(
                fn ($submission): array => [(int) $submission->id_pengajuan, $submission->row_number],
                $submissions->items()
            ) === [[4, 1], [3, 2], [2, 3], [1, 4]])
            ->assertViewHas('roleRows', fn ($rows): bool => $rows->first()['total'] === 4)
            ->assertViewHas('trendRows', fn ($rows): bool => $rows->count() === 7)
            ->assertViewHas('maxDailyTotal', 1);

        DB::table('form_pengajuan')->where('id_pengajuan', 1)->update(['status' => 'diproses']);
        DB::table('registrasi')->insert(['status' => 'menunggu']);

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin',
        ])->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('pendingSubmissions', 3)
            ->assertViewHas('processingSubmissions', 1)
            ->assertViewHas('pendingRegistrations', 1)
            ->assertSee('admin-nav-count">1', false);
        DB::table('form_pengajuan')->where('id_pengajuan', 1)->update(['status' => 'menunggu']);

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin',
        ])->get(route('admin.submissions.index'))
            ->assertOk()
            ->assertSee('aria-label="Breadcrumb"', false)
            ->assertSee('admin-nav-count">1', false)
            ->assertSee('Pengajuan')
            ->assertSee('Daftar pengajuan')
            ->assertSee('<th scope="col">No.</th>', false)
            ->assertDontSee('<th scope="col">Jenis pengajuan</th>', false)
            ->assertSee('Karya pengajuan 4')
            ->assertViewHas('totalSubmissions', 4)
            ->assertViewHas('pendingSubmissions', 4);

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin',
        ])->get(route('admin.submissions.index', ['search' => 'SC-001', 'role' => 'mahasiswa', 'status' => 'menunggu']))
            ->assertOk()
            ->assertSee('Karya pengajuan 1')
            ->assertDontSee('Karya pengajuan 4')
            ->assertViewHas('submissions', fn ($submissions): bool => $submissions->total() === 1);

        foreach (range(5, 12) as $attempt) {
            DB::table('form_pengajuan')->insert([
                'nama_lengkap' => "Pemohon {$attempt}",
                'nim_nip' => '123456789',
                'judul_karya' => "Karya pengajuan {$attempt}",
                'jenis_pengaju' => 'mahasiswa',
                'tujuan_cek' => 'Skripsi',
                'jenis_pengajuan' => 'skripsi',
                'status' => 'menunggu',
                'tanggal_pengajuan' => '2020-01-01 09:00:00',
            ]);
        }

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin',
        ])->get(route('admin.submissions.index'))
            ->assertOk()
            ->assertSee('<th scope="col">No.</th>', false)
            ->assertSee('<td>1</td>', false)
            ->assertSee('<td>10</td>', false)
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
            ->assertDontSee('Menampilkan 1–10 dari', false)
            ->assertDontSee('Terbaru lebih dulu')
            ->assertViewHas('submissions', fn ($submissions): bool => $submissions->count() === 10
                && $submissions->first()->id_pengajuan === 12
                && $submissions->last()->id_pengajuan === 3
                && array_map(
                    fn ($submission): int => (int) $submission->id_pengajuan,
                    $submissions->items()
                ) === range(12, 3)
                && array_map(
                    fn ($submission): int => $submission->row_number,
                    $submissions->items()
                ) === range(1, 10));

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin',
        ])->get(route('admin.submissions.index', [
            'search' => 'Karya',
            'role' => 'mahasiswa',
            'status' => 'menunggu',
            'page' => 2,
        ]))
            ->assertOk()
            ->assertSeeInOrder(['<td>11</td>', '<td>12</td>'], false)
            ->assertSee('search=Karya&amp;role=mahasiswa&amp;status=menunggu', false)
            ->assertViewHas('submissions', fn ($submissions): bool => $submissions->currentPage() === 2
                && $submissions->count() === 2
                && $submissions->first()->id_pengajuan === 2
                && $submissions->last()->id_pengajuan === 1
                && array_map(
                    fn ($submission): int => $submission->row_number,
                    $submissions->items()
                ) === [11, 12]);
    }
}
