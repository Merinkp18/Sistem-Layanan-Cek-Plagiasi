<?php

namespace App\Http\Controllers;

use App\Services\AdminReportPdfGenerator;
use App\Services\AdminReportService;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class AdminReportController extends Controller
{
    public function index(Request $request, AdminReportService $reportService): View
    {
        $validated = $request->validate([
            'report_type' => ['nullable', Rule::in(['weekly', 'monthly', 'summary'])],
            'year' => ['required_if:report_type,weekly,monthly,summary', 'nullable', 'integer', 'between:2000,2100'],
            'month' => ['required_if:report_type,weekly', 'nullable', 'integer', 'between:1,12'],
            'week_start' => ['nullable', 'date_format:Y-m-d'],
            'quarter' => ['required_if:report_type,monthly', 'nullable', 'integer', 'between:1,4'],
        ]);
        $hasPeriod = isset($validated['report_type'], $validated['year'])
            && ($validated['report_type'] !== 'weekly' || isset($validated['week_start']))
            && ($validated['report_type'] !== 'monthly' || isset($validated['quarter']));
        $period = $hasPeriod
            ? $reportService->period($validated['report_type'], $validated)
            : null;
        $statistics = $period ? $reportService->statistics($period) : null;
        $previewRows = $period
            ? $reportService->query($period)->orderByDesc('id_pengajuan')->paginate(10, ['*'], 'preview_page')->withQueryString()
            : null;

        return view('admin.reports', [
            'adminName' => $request->session()->get('actor_name', 'Admin'),
            'pendingSubmissions' => DB::table('form_pengajuan')->where('status', 'menunggu')->count(),
            'reports' => DB::table('admin_report_downloads')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(10, ['*'], 'history_page'),
            'years' => $reportService->availableYears(),
            'selected' => $validated,
            'weeks' => $reportService->weeksForMonth(
                (int) ($validated['year'] ?? now()->year),
                (int) ($validated['month'] ?? now()->month)
            ),
            'period' => $period,
            'statistics' => $statistics,
            'previewRows' => $previewRows,
        ]);
    }

    public function download(
        Request $request,
        AdminReportService $reportService,
        AdminReportPdfGenerator $pdfGenerator
    ): Response {
        $validated = $request->validate([
            'report_type' => ['nullable', 'required_without:report_history_id', Rule::in(['weekly', 'monthly', 'summary'])],
            'year' => ['required_if:report_type,weekly,monthly,summary', 'nullable', 'integer', 'between:2000,2100'],
            'month' => ['required_if:report_type,weekly', 'nullable', 'integer', 'between:1,12'],
            'week_start' => ['required_if:report_type,weekly', 'nullable', 'date_format:Y-m-d'],
            'quarter' => ['required_if:report_type,monthly', 'nullable', 'integer', 'between:1,4'],
            'format' => ['nullable', Rule::in(['pdf', 'xlsx'])],
            'report_history_id' => ['nullable', 'integer', 'exists:admin_report_downloads,id'],
        ]);
        $history = isset($validated['report_history_id'])
            ? DB::table('admin_report_downloads')->where('id', $validated['report_history_id'])->first()
            : null;
        abort_if(isset($validated['report_history_id']) && $history === null, 404);

        $period = $history
            ? $reportService->fromHistory($history)
            : $reportService->period($validated['report_type'], $validated);
        $format = $validated['format'] ?? 'xlsx';
        $statistics = $reportService->statistics($period);
        $createdAt = now();
        $filenameDate = $period['start']?->format('Y-m-d') ?? 'seluruh-data';
        $filename = 'Laporan_'.str_replace([' ', '(', ')'], ['_', '', ''], $period['name']).'_'.$filenameDate.'.'.$format;
        $rowsQuery = $reportService->query($period)->orderByDesc('id_pengajuan');
        $reportData = [
            'period' => $period,
            'statistics' => $statistics,
            'createdAt' => $createdAt,
            'statusLabel' => fn (string $status): string => $reportService->statusLabel($status),
            'userTypeLabel' => fn (string $type): string => $reportService->userTypeLabel($type),
        ];

        if ($format === 'pdf') {
            $contents = $pdfGenerator->generate(
                $period,
                $statistics,
                $createdAt,
                $rowsQuery->get(),
                $reportData['statusLabel'],
                $reportData['userTypeLabel']
            );
            $this->recordDownload($request, $period);

            return response()->streamDownload(static fn () => print $contents, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        }

        return $this->downloadExcel($request, $period, $statistics, $rowsQuery, $reportData, $filename);
    }

    private function downloadExcel(
        Request $request,
        array $period,
        array $statistics,
        Builder $rowsQuery,
        array $reportData,
        string $filename
    ): Response {
        $worksheetPath = tempnam(sys_get_temp_dir(), 'silacek-worksheet-');
        $workbookPath = tempnam(sys_get_temp_dir(), 'silacek-report-');
        if ($worksheetPath === false || $workbookPath === false) {
            if (is_string($worksheetPath)) {
                $this->removeTemporaryFile($worksheetPath);
            }
            if (is_string($workbookPath)) {
                $this->removeTemporaryFile($workbookPath);
            }
            throw new RuntimeException('Tidak dapat menyiapkan berkas sementara untuk laporan.');
        }

        $worksheet = fopen($worksheetPath, 'wb');
        if ($worksheet === false) {
            $this->removeTemporaryFile($worksheetPath);
            $this->removeTemporaryFile($workbookPath);
            throw new RuntimeException('Tidak dapat menulis lembar kerja laporan.');
        }

        $rowNumber = 0;
        $writeRow = function (array $values, int $style = 0) use ($worksheet, &$rowNumber): void {
            $rowNumber++;
            $xml = '<row r="'.$rowNumber.'">';
            foreach ($values as $index => $value) {
                $columnNumber = $index + 1;
                $column = '';
                while ($columnNumber > 0) {
                    $remainder = ($columnNumber - 1) % 26;
                    $column = chr(65 + $remainder).$column;
                    $columnNumber = intdiv($columnNumber - 1, 26);
                }
                $cellReference = $column.$rowNumber;
                $styleAttribute = $style > 0 ? ' s="'.$style.'"' : '';
                if (is_int($value)) {
                    $xml .= '<c r="'.$cellReference.'"'.$styleAttribute.'><v>'.$value.'</v></c>';
                } else {
                    $text = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $xml .= '<c r="'.$cellReference.'"'.$styleAttribute.' t="inlineStr"><is><t xml:space="preserve">'.$text.'</t></is></c>';
                }
            }
            if (fwrite($worksheet, $xml.'</row>') === false) {
                throw new RuntimeException('Gagal menulis baris laporan.');
            }
        };
        $workbookReady = false;

        try {
            $sheetStart = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>';
            foreach ([8, 24, 18, 16, 45, 20, 32, 26] as $index => $width) {
                $column = $index + 1;
                $sheetStart .= '<col min="'.$column.'" max="'.$column.'" width="'.$width.'" customWidth="1"/>';
            }
            $sheetStart .= '</cols><sheetData>';
            if (fwrite($worksheet, $sheetStart) === false) {
                throw new RuntimeException('Gagal menyiapkan lembar kerja laporan.');
            }

            $writeRow(['LAPORAN '.strtoupper($period['name']).' SILACEK'], 1);
            $writeRow(['Nama Instansi', 'SILACEK - Perpustakaan UIN Siber Syekh Nurjati Cirebon']);
            $writeRow(['Jenis Laporan', $period['name']]);
            $writeRow(['Periode Laporan', $period['label']]);
            $writeRow(['Tanggal Pembuatan', $reportData['createdAt']->format('d-m-Y H:i')]);
            $writeRow(['Ringkasan Laporan', 'Rekap aktivitas layanan pengecekan plagiarisme untuk periode '.$period['label'].'. Total pengajuan: '.$statistics['total'].'.']);
            $writeRow(['Total Pengajuan', $statistics['total']]);
            $writeRow(['Menunggu', $statistics['statuses']['menunggu']]);
            $writeRow(['Dokumen Sedang Diverifikasi', $statistics['statuses']['diproses']]);
            $writeRow(['Selesai', $statistics['statuses']['selesai']]);
            $writeRow(['Ditolak', $statistics['statuses']['ditolak']]);
            $writeRow(['Mahasiswa', $statistics['users']['mahasiswa']]);
            $writeRow(['Dosen', $statistics['users']['dosen']]);
            $writeRow(['Pegawai', $statistics['users']['pegawai']]);
            $writeRow([]);
            $writeRow(['No.', 'Nama Pengaju', 'NIM/NIP', 'Jenis Pengguna', 'Judul Karya Ilmiah', 'Tanggal Pengajuan', 'Status', 'Tanggal Pengiriman Hasil'], 2);

            $number = 0;
            $rowsQuery->chunk(500, function ($rows) use ($writeRow, &$number, $reportData): void {
                foreach ($rows as $row) {
                    $number++;
                    $writeRow([
                        $number,
                        $row->nama_lengkap,
                        $row->nim_nip,
                        ($reportData['userTypeLabel'])($row->jenis_pengaju),
                        $row->judul_karya,
                        Carbon::parse($row->tanggal_pengajuan)->format('d-m-Y H:i'),
                        ($reportData['statusLabel'])($row->status),
                        isset($row->hasil_email_sent_at) && $row->hasil_email_sent_at
                            ? Carbon::parse($row->hasil_email_sent_at)->format('d-m-Y H:i')
                            : '',
                    ]);
                }
            });
            $writeRow([]);
            $writeRow(['Keterangan', $statistics['statuses']['selesai'].' pengajuan selesai, '.$statistics['statuses']['menunggu'].' menunggu, '.$statistics['statuses']['diproses'].' sedang diverifikasi, dan '.$statistics['statuses']['ditolak'].' ditolak.']);

            if (fwrite($worksheet, '</sheetData></worksheet>') === false || ! fclose($worksheet)) {
                throw new RuntimeException('Gagal menyelesaikan lembar kerja laporan.');
            }

            $zip = new \ZipArchive;
            if ($zip->open($workbookPath, \ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Tidak dapat membuat berkas Excel laporan.');
            }
            $files = [
                '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
                '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Laporan SILACEK" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
                'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="10"/><name val="Arial"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="12"/><name val="Arial"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF294D78"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyAlignment="1"><alignment wrapText="1" vertical="center"/></xf></cellXfs></styleSheet>',
            ];
            foreach ($files as $path => $contents) {
                if (! $zip->addFromString($path, $contents)) {
                    throw new RuntimeException('Gagal menyusun berkas Excel laporan.');
                }
            }
            if (! $zip->addFile($worksheetPath, 'xl/worksheets/sheet1.xml') || ! $zip->close()) {
                throw new RuntimeException('Gagal menyelesaikan berkas Excel laporan.');
            }

            $this->recordDownload($request, $period);
            $workbookReady = true;
        } finally {
            if (is_resource($worksheet)) {
                fclose($worksheet);
            }
            $this->removeTemporaryFile($worksheetPath);
            if (! $workbookReady) {
                $this->removeTemporaryFile($workbookPath);
            }
        }

        return response()->download($workbookPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function recordDownload(Request $request, array $period): void
    {
        DB::table('admin_report_downloads')->insert([
            'report_type' => $period['type'],
            'period_start' => $period['start']?->toDateString(),
            'period_end' => $period['end']?->toDateString(),
            'created_by' => $request->session()->get('actor_name', 'Admin'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function removeTemporaryFile(string $path): void
    {
        if (is_file($path) && ! unlink($path)) {
            Log::warning('Tidak dapat menghapus berkas sementara laporan.', ['path' => $path]);
        }
    }
}
