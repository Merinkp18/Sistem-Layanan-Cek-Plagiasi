<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AdminReportService
{
    public function availableYears(): array
    {
        $minimum = DB::table('form_pengajuan')->min('tanggal_pengajuan');
        $maximum = DB::table('form_pengajuan')->max('tanggal_pengajuan');
        $currentYear = Carbon::today()->year;

        if ($minimum === null || $maximum === null) {
            return [$currentYear];
        }

        return range(Carbon::parse($maximum)->year, Carbon::parse($minimum)->year);
    }

    public function weeksForMonth(int $year, int $month): array
    {
        $monthStart = Carbon::create($year, $month, 1)->startOfDay();
        $weekStart = $monthStart->copy()->startOfWeek(Carbon::MONDAY);
        $monthEnd = $monthStart->copy()->endOfMonth();
        $weeks = [];

        while ($weekStart->lte($monthEnd)) {
            $weekEnd = $weekStart->copy()->addDays(6);
            $weeks[] = [
                'start' => $weekStart->toDateString(),
                'end' => $weekEnd->toDateString(),
                'label' => $weekStart->locale('id')->translatedFormat('d F Y')
                    .' - '.$weekEnd->locale('id')->translatedFormat('d F Y'),
            ];
            $weekStart->addWeek();
        }

        return $weeks;
    }

    public function period(string $type, array $filters): array
    {
        if ($type === 'weekly') {
            $year = (int) $filters['year'];
            $month = (int) $filters['month'];
            $week = collect($this->weeksForMonth($year, $month))
                ->firstWhere('start', $filters['week_start']);

            if ($week === null) {
                throw ValidationException::withMessages([
                    'week_start' => 'Minggu yang dipilih tidak tersedia pada bulan tersebut.',
                ]);
            }

            return [
                'type' => $type,
                'name' => 'Mingguan',
                'start' => Carbon::parse($week['start']),
                'end' => Carbon::parse($week['end']),
                'label' => $week['label'],
            ];
        }

        $year = (int) $filters['year'];

        if ($type === 'monthly') {
            $quarter = (int) $filters['quarter'];
            $startMonth = (($quarter - 1) * 3) + 1;
            $start = Carbon::create($year, $startMonth, 1)->startOfDay();

            return [
                'type' => $type,
                'name' => 'Bulanan (Triwulan '.$this->romanNumeral($quarter).')',
                'start' => $start,
                'end' => $start->copy()->addMonths(3)->subDay(),
                'label' => $start->locale('id')->translatedFormat('d F Y')
                    .' - '.$start->copy()->addMonths(3)->subDay()->locale('id')->translatedFormat('d F Y'),
            ];
        }

        return [
            'type' => 'summary',
            'name' => 'Ringkasan Tahunan',
            'start' => Carbon::create($year, 1, 1)->startOfDay(),
            'end' => Carbon::create($year, 12, 31)->startOfDay(),
            'label' => (string) $year,
        ];
    }

    public function fromHistory(object $history): array
    {
        $type = in_array($history->report_type, ['weekly', 'monthly', 'summary'], true)
            ? $history->report_type
            : 'summary';
        $start = $history->period_start ? Carbon::parse($history->period_start) : null;
        $end = $history->period_end ? Carbon::parse($history->period_end) : null;

        return [
            'type' => $type,
            'name' => match ($type) {
                'weekly' => 'Mingguan',
                'monthly' => $start && $end && $start->format('Y-m') === $end->format('Y-m')
                    ? 'Bulanan'
                    : 'Bulanan (Triwulan)',
                default => 'Ringkasan Tahunan',
            },
            'start' => $start,
            'end' => $end,
            'label' => match ($type) {
                'weekly' => $start && $end
                    ? $start->locale('id')->translatedFormat('d F Y').' - '.$end->locale('id')->translatedFormat('d F Y')
                    : 'Periode tidak tercatat',
                'monthly' => $start && $end
                    ? $start->locale('id')->translatedFormat('d F Y').' - '.$end->locale('id')->translatedFormat('d F Y')
                    : 'Periode tidak tercatat',
                default => $start && $end && $start->year === $end->year
                    ? (string) $start->year
                    : 'Seluruh Data',
            },
        ];
    }

    public function query(array $period): Builder
    {
        $query = DB::table('form_pengajuan');

        if ($period['start'] instanceof Carbon) {
            $query->whereDate('tanggal_pengajuan', '>=', $period['start']->toDateString());
        }

        if ($period['end'] instanceof Carbon) {
            $query->whereDate('tanggal_pengajuan', '<=', $period['end']->toDateString());
        }

        $columns = [
            'id_pengajuan',
            'nama_lengkap',
            'nim_nip',
            'jenis_pengaju',
            'judul_karya',
            'tanggal_pengajuan',
            'status',
        ];
        if (Schema::hasColumn('form_pengajuan', 'jenis_pengajuan')) {
            $columns[] = 'jenis_pengajuan';
        }
        if (Schema::hasColumn('form_pengajuan', 'hasil_email_sent_at')) {
            $columns[] = 'hasil_email_sent_at';
        }

        return $query->select($columns);
    }

    public function statistics(array $period): array
    {
        $query = $this->query($period);
        $total = (clone $query)->count();
        $statuses = (clone $query)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');
        $users = (clone $query)
            ->select('jenis_pengaju', DB::raw('COUNT(*) as total'))
            ->groupBy('jenis_pengaju')
            ->pluck('total', 'jenis_pengaju');

        return [
            'total' => $total,
            'statuses' => [
                'menunggu' => (int) ($statuses['menunggu'] ?? 0),
                'diproses' => (int) ($statuses['diproses'] ?? 0),
                'selesai' => (int) ($statuses['selesai'] ?? 0),
                'ditolak' => (int) ($statuses['ditolak'] ?? 0),
            ],
            'users' => [
                'mahasiswa' => (int) ($users['mahasiswa'] ?? 0),
                'dosen' => (int) ($users['dosen'] ?? 0),
                'pegawai' => (int) (($users['staff'] ?? 0) + ($users['staf'] ?? 0) + ($users['pegawai'] ?? 0)),
            ],
        ];
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            'menunggu' => 'Menunggu',
            'diproses' => 'Dokumen Sedang Diverifikasi',
            'selesai' => 'Selesai',
            'ditolak' => 'Ditolak',
            default => ucfirst($status),
        };
    }

    public function userTypeLabel(string $type): string
    {
        return match ($type) {
            'mahasiswa' => 'Mahasiswa',
            'dosen' => 'Dosen',
            'staff', 'staf', 'pegawai' => 'Pegawai',
            default => ucfirst($type),
        };
    }

    private function romanNumeral(int $number): string
    {
        return [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV'][$number];
    }
}
