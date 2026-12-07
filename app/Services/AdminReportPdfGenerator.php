<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use RuntimeException;

class AdminReportPdfGenerator
{
    private const PAGE_WIDTH = 841.89;

    private const PAGE_HEIGHT = 595.28;

    private const LEFT = 28;

    private const COLUMN_WIDTHS = [25, 100, 65, 58, 220, 75, 100, 145];

    public function generate(
        array $period,
        array $statistics,
        Carbon $createdAt,
        iterable $rows,
        callable $statusLabel,
        callable $userTypeLabel
    ): string {
        $pages = [];
        $commands = [];
        $rowTop = $this->startPage($commands, $period, $statistics, $createdAt, true);
        $rowNumber = 0;

        foreach ($rows as $row) {
            $rowNumber++;
            $cells = [
                (string) $rowNumber,
                $row->nama_lengkap,
                $row->nim_nip,
                $userTypeLabel($row->jenis_pengaju),
                $row->judul_karya,
                Carbon::parse($row->tanggal_pengajuan)->locale('id')->translatedFormat('d M Y'),
                $statusLabel($row->status),
                isset($row->hasil_email_sent_at) && $row->hasil_email_sent_at
                    ? Carbon::parse($row->hasil_email_sent_at)->locale('id')->translatedFormat('d M Y, H:i')
                    : '-',
            ];
            $lines = $this->wrapCells($cells);
            $lineCount = max(array_map('count', $lines));
            $rowHeight = max(15, $lineCount * 8 + 5);

            if ($rowTop + $rowHeight > self::PAGE_HEIGHT - 32) {
                $this->drawFooter($commands, count($pages) + 1);
                $pages[] = implode("\n", $commands);
                $commands = [];
                $rowTop = $this->startPage($commands, $period, $statistics, $createdAt, false);
            }

            if ($rowNumber % 2 === 0) {
                $this->rectangle($commands, self::LEFT, $rowTop, array_sum(self::COLUMN_WIDTHS), $rowHeight, '0.96 0.975 0.985');
            }
            $this->line($commands, self::LEFT, $rowTop + $rowHeight, self::LEFT + array_sum(self::COLUMN_WIDTHS), $rowTop + $rowHeight, '0.82 0.87 0.91');
            $x = self::LEFT;
            foreach ($lines as $columnIndex => $cellLines) {
                foreach ($cellLines as $lineIndex => $line) {
                    $this->text(
                        $commands,
                        $x + 3,
                        $rowTop + 10 + ($lineIndex * 8),
                        $line,
                        6.2,
                        false
                    );
                }
                $x += self::COLUMN_WIDTHS[$columnIndex];
            }
            $rowTop += $rowHeight;
        }

        $conclusion = sprintf(
            'Kesimpulan: %s selesai, %s menunggu, %s sedang diverifikasi, dan %s ditolak.',
            number_format($statistics['statuses']['selesai']),
            number_format($statistics['statuses']['menunggu']),
            number_format($statistics['statuses']['diproses']),
            number_format($statistics['statuses']['ditolak'])
        );
        if ($rowTop + 27 > self::PAGE_HEIGHT - 28) {
            $this->drawFooter($commands, count($pages) + 1);
            $pages[] = implode("\n", $commands);
            $commands = [];
            $rowTop = $this->startPage($commands, $period, $statistics, $createdAt, false);
        }
        $this->rectangle($commands, self::LEFT, $rowTop + 5, array_sum(self::COLUMN_WIDTHS), 20, '0.94 0.975 0.97');
        $this->text($commands, self::LEFT + 5, $rowTop + 18, $conclusion, 7, false);
        $this->drawFooter($commands, count($pages) + 1);
        $pages[] = implode("\n", $commands);

        return $this->buildDocument($pages);
    }

    private function startPage(array &$commands, array $period, array $statistics, Carbon $createdAt, bool $firstPage): float
    {
        $this->text($commands, self::LEFT, 29, 'LAPORAN '.mb_strtoupper($period['name']), 15, true, '0.16 0.30 0.47');
        $this->text($commands, self::LEFT, 43, 'SILACEK - Perpustakaan UIN Siber Syekh Nurjati Cirebon', 8, true);
        $this->text(
            $commands,
            self::LEFT,
            56,
            'Jenis: '.$period['name'].' | Periode: '.$period['label'].' | Dibuat: '.$createdAt->locale('id')->translatedFormat('d F Y, H:i'),
            7,
            false,
            '0.35 0.43 0.51'
        );

        $tableTop = 73;
        if ($firstPage) {
            $this->text($commands, self::LEFT, 73, 'Ringkasan Laporan', 9, true, '0.16 0.30 0.47');
            $this->text(
                $commands,
                self::LEFT,
                86,
                'Rekap aktivitas layanan pengecekan plagiarisme untuk periode '.$period['label'].'. Total pengajuan: '.number_format($statistics['total']).'.',
                7,
                false
            );
            $statuses = [
                ['Total Pengajuan', $statistics['total']],
                ['Menunggu', $statistics['statuses']['menunggu']],
                ['Diverifikasi', $statistics['statuses']['diproses']],
                ['Selesai', $statistics['statuses']['selesai']],
                ['Ditolak', $statistics['statuses']['ditolak']],
            ];
            $cardWidth = array_sum(self::COLUMN_WIDTHS) / count($statuses);
            foreach ($statuses as $index => [$label, $value]) {
                $x = self::LEFT + ($index * $cardWidth);
                $this->rectangle($commands, $x, 96, $cardWidth - 3, 29, '0.95 0.97 0.98');
                $this->text($commands, $x + 4, 108, $label, 6.5, false, '0.38 0.47 0.55');
                $this->text($commands, $x + 4, 120, number_format($value), 10, true, '0.16 0.30 0.47');
            }
            $this->text(
                $commands,
                self::LEFT,
                139,
                'Jenis pengguna: Mahasiswa '.$statistics['users']['mahasiswa'].' | Dosen '.$statistics['users']['dosen'].' | Pegawai '.$statistics['users']['pegawai'],
                7,
                false
            );
            $this->text($commands, self::LEFT, 157, 'Rincian Data Pengajuan', 9, true, '0.16 0.30 0.47');
            $tableTop = 164;
        } else {
            $this->text($commands, self::LEFT, 72, 'Rincian Data Pengajuan (lanjutan)', 9, true, '0.16 0.30 0.47');
            $tableTop = 79;
        }

        $headers = ['No.', 'Nama Pengaju', 'NIM/NIP', 'Jenis Pengguna', 'Judul Karya Ilmiah', 'Tgl. Pengajuan', 'Status', 'Tgl. Pengiriman Hasil'];
        $this->rectangle($commands, self::LEFT, $tableTop, array_sum(self::COLUMN_WIDTHS), 18, '0.16 0.30 0.47');
        $x = self::LEFT;
        foreach ($headers as $index => $header) {
            $this->text($commands, $x + 3, $tableTop + 12, $header, 6, true, '1 1 1');
            $x += self::COLUMN_WIDTHS[$index];
        }

        return $tableTop + 18;
    }

    private function wrapCells(array $cells): array
    {
        $wrapped = [];
        foreach ($cells as $index => $cell) {
            $maxChars = max(4, (int) floor((self::COLUMN_WIDTHS[$index] - 6) / 3.2));
            $lines = $this->wrapText((string) $cell, $maxChars);
            $wrapped[] = $lines ?: [''];
        }

        return $wrapped;
    }

    private function wrapText(string $text, int $maxChars): array
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [''];
        $lines = [];
        $line = '';
        foreach ($words as $word) {
            $characters = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [$word];
            foreach (array_chunk($characters, $maxChars) as $chunk) {
                $part = implode('', $chunk);
                if ($line !== '' && count(preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY)) + count($chunk) + 1 > $maxChars) {
                    $lines[] = $line;
                    $line = '';
                }
                if ($line !== '') {
                    $line .= ' ';
                }
                $line .= $part;
                if (count($chunk) === $maxChars) {
                    $lines[] = $line;
                    $line = '';
                }
            }
        }

        if ($line !== '' || $lines === []) {
            $lines[] = $line;
        }

        return $lines;
    }

    private function text(
        array &$commands,
        float $x,
        float $top,
        string $text,
        float $size,
        bool $bold,
        string $color = '0.2 0.27 0.34'
    ): void {
        $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        if ($encoded === false) {
            throw new RuntimeException('Tidak dapat mengodekan teks laporan ke format PDF.');
        }
        $escaped = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ''], $encoded);
        $font = $bold ? 'F2' : 'F1';
        $y = self::PAGE_HEIGHT - $top;
        $commands[] = sprintf(
            'BT /%s %.2F Tf %s rg 1 0 0 1 %.2F %.2F Tm (%s) Tj ET',
            $font,
            $size,
            $color,
            $x,
            $y,
            $escaped
        );
    }

    private function rectangle(array &$commands, float $x, float $top, float $width, float $height, string $color): void
    {
        $y = self::PAGE_HEIGHT - $top - $height;
        $commands[] = sprintf('q %s rg %.2F %.2F %.2F %.2F re f Q', $color, $x, $y, $width, $height);
    }

    private function line(array &$commands, float $x1, float $top, float $x2, float $top2, string $color): void
    {
        $y1 = self::PAGE_HEIGHT - $top;
        $y2 = self::PAGE_HEIGHT - $top2;
        $commands[] = sprintf('q %s RG 0.3 w %.2F %.2F m %.2F %.2F l S Q', $color, $x1, $y1, $x2, $y2);
    }

    private function drawFooter(array &$commands, int $page): void
    {
        $this->text($commands, self::PAGE_WIDTH - 72, self::PAGE_HEIGHT - 12, 'Halaman '.$page, 7, false, '0.46 0.53 0.60');
    }

    private function buildDocument(array $pages): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids ['.implode(' ', array_map(
                static fn (int $pageIndex): string => (5 + ($pageIndex * 2)).' 0 R',
                array_keys($pages)
            )).'] /Count '.count($pages).' >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        foreach ($pages as $index => $content) {
            $pageObject = 5 + ($index * 2);
            $contentObject = $pageObject + 1;
            $objects[$pageObject] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 841.89 595.28] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.$contentObject.' 0 R >>';
            $objects[$contentObject] = '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream";
        }
        ksort($objects);

        $document = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($document);
            $document .= $id." 0 obj\n".$object."\nendobj\n";
        }
        $xrefOffset = strlen($document);
        $document .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        for ($id = 1; $id <= count($objects); $id++) {
            $document .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }
        $document .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xrefOffset."\n%%EOF";

        return $document;
    }
}
