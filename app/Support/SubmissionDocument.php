<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class SubmissionDocument
{
    private const MIME_TYPES = [
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    public function store(UploadedFile $file, string $directory): string
    {
        $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $originalName = preg_replace('/[\x00-\x1F\x7F]/', '', $originalName) ?? '';
        $originalName = trim($originalName, " .");

        if ($originalName === '' || $originalName === '.' || $originalName === '..') {
            $extension = strtolower($file->getClientOriginalExtension());
            $originalName = 'dokumen'.($extension !== '' ? '.'.$extension : '');
        }

        if (mb_strlen($originalName) > 190) {
            $extension = pathinfo($originalName, PATHINFO_EXTENSION);
            $suffix = $extension !== '' ? '.'.$extension : '';
            $originalName = mb_substr($originalName, 0, 190 - mb_strlen($suffix)).$suffix;
        }

        $storedPath = $file->storeAs($directory.'/'.Str::uuid(), $originalName, 'local');
        if (! is_string($storedPath) || $storedPath === '') {
            throw new \RuntimeException('Dokumen gagal disimpan ke penyimpanan.');
        }

        return $storedPath;
    }

    public function mimeType(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($this->hasLegacyWordSignature($path)) {
            return self::MIME_TYPES['doc'];
        }

        if ($this->isWordOpenXmlDocument($path)) {
            return self::MIME_TYPES['docx'];
        }

        if (isset(self::MIME_TYPES[$extension])) {
            return self::MIME_TYPES[$extension];
        }

        return Storage::disk('local')->mimeType($path) ?: 'application/octet-stream';
    }

    public function downloadName(
        string $path,
        string $field,
        ?string $applicantName = null,
        ?string $category = null,
        ?string $submitterType = null
    ): string {
        $extension = $this->extension($path);

        if ($field === 'file_hasil_cek') {
            $role = match (Str::lower(trim((string) $submitterType))) {
                'mahasiswa' => 'Mahasiswa',
                'dosen' => 'Dosen',
                'staff' => 'Staff',
                default => 'Pengguna',
            };

            return 'Dokumen Hasil Pengecekan '.$role.'.'.$extension;
        }

        if (in_array($field, ['file_karya', 'file_sk'], true)) {
            $name = $this->safeFilenamePart($applicantName);
            $isStudent = Str::lower(trim((string) $submitterType)) === 'mahasiswa';
            $prefix = $field === 'file_sk'
                ? ($isStudent ? 'SK' : 'File_Pendukung_Penelitian')
                : match ($isStudent ? Str::lower(trim((string) $category)) : '') {
                    'proposal' => 'Proposal',
                    'skripsi' => 'Skripsi',
                    default => 'Karya_Ilmiah',
                };

            return $prefix.'_'.$name.'.'.$extension;
        }

        return basename($path);
    }

    private function extension(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $wordExtension = match (true) {
            $this->hasLegacyWordSignature($path) => 'doc',
            $this->isWordOpenXmlDocument($path) => 'docx',
            default => null,
        };
        $mimeExtension = match ($this->mimeType($path)) {
            self::MIME_TYPES['pdf'] => 'pdf',
            self::MIME_TYPES['doc'] => 'doc',
            self::MIME_TYPES['docx'] => 'docx',
            self::MIME_TYPES['jpg'] => 'jpg',
            self::MIME_TYPES['jpeg'] => 'jpeg',
            self::MIME_TYPES['png'] => 'png',
            default => null,
        };

        if ($wordExtension !== null) {
            return $wordExtension;
        }

        if ($extension === '' || in_array($extension, ['bin', 'tmp'], true)) {
            return $mimeExtension ?? ($extension !== '' ? $extension : 'bin');
        }

        return preg_replace('/[^a-z0-9]/', '', $extension) ?: 'bin';
    }

    private function safeFilenamePart(?string $value): string
    {
        $value = trim((string) $value);
        $safe = preg_replace('/[^\pL\pN]+/u', '_', $value);
        $safe = trim(is_string($safe) ? $safe : '', '_');

        return $safe !== '' ? $safe : 'Pengaju';
    }

    private function hasLegacyWordSignature(string $path): bool
    {
        $stream = Storage::disk('local')->readStream($path);
        if (! is_resource($stream)) {
            return false;
        }

        try {
            return fread($stream, 8) === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
        } finally {
            fclose($stream);
        }
    }

    private function isWordOpenXmlDocument(string $path): bool
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (! in_array($extension, ['docx', 'bin', 'zip'], true) || ! class_exists(ZipArchive::class)) {
            return false;
        }

        $absolutePath = Storage::disk('local')->path($path);
        $archive = new ZipArchive();
        if ($archive->open($absolutePath) !== true) {
            return false;
        }

        $isWordDocument = $archive->locateName('[Content_Types].xml') !== false
            && $archive->locateName('word/document.xml') !== false;
        $archive->close();

        return $isWordDocument;
    }
}
