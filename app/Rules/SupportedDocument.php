<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use ZipArchive;

class SupportedDocument implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            $fail('File harus berupa PDF, DOC, atau DOCX yang valid.');

            return;
        }

        $extension = strtolower($value->getClientOriginalExtension());
        $mimeType = strtolower((string) $value->getMimeType());

        $isSupported = match ($extension) {
            'pdf' => in_array($mimeType, ['application/pdf', 'application/x-pdf', 'application/octet-stream'], true)
                && $this->hasPdfSignature($value),
            'doc' => in_array($mimeType, [
                'application/msword',
                'application/vnd.ms-office',
                'application/x-ole-storage',
                'application/cdfv2',
                'application/x-cfb',
                'application/octet-stream',
            ], true) && $this->isLegacyWordDocument($value),
            'docx' => in_array($mimeType, [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip',
                'application/x-zip',
                'application/x-zip-compressed',
                'application/octet-stream',
            ], true) && $this->isWordOpenXmlDocument($value),
            default => false,
        };

        if (! $isSupported) {
            $fail('File harus berupa PDF, DOC, atau DOCX yang valid.');
        }
    }

    private function isLegacyWordDocument(UploadedFile $file): bool
    {
        return $this->startsWith($file, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1");
    }

    private function hasPdfSignature(UploadedFile $file): bool
    {
        $path = $file->getRealPath();
        if (! is_string($path)) {
            return false;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }

        try {
            return str_contains((string) fread($handle, 1024), '%PDF-');
        } finally {
            fclose($handle);
        }
    }

    private function isWordOpenXmlDocument(UploadedFile $file): bool
    {
        if (! class_exists(ZipArchive::class)) {
            return false;
        }

        $archive = new ZipArchive();
        $path = $file->getRealPath();

        if (! is_string($path) || $archive->open($path) !== true) {
            return false;
        }

        $contentTypesIndex = $archive->locateName('[Content_Types].xml');
        $documentIndex = $archive->locateName('word/document.xml');
        $isWordDocument = $contentTypesIndex !== false
            && $documentIndex !== false
            && $archive->numFiles <= 1000
            && $this->hasSafeArchiveEntries($archive)
            && $this->hasWordDocumentContentType($archive, $contentTypesIndex);
        $archive->close();

        return $isWordDocument;
    }

    private function hasSafeArchiveEntries(ZipArchive $archive): bool
    {
        $totalUncompressedSize = 0;
        $seenEntries = [];

        for ($index = 0; $index < $archive->numFiles; $index++) {
            $entry = $archive->statIndex($index);
            if (! is_array($entry) || ! isset($entry['name'], $entry['size'])) {
                return false;
            }

            $name = str_replace('\\', '/', $entry['name']);
            $normalizedName = strtolower($name);
            if (
                str_starts_with($name, '/')
                || str_contains($name, "\0")
                || preg_match('~(?:^|/)\.\.(?:/|$)~', $name) === 1
                || isset($seenEntries[$normalizedName])
                || str_ends_with($normalizedName, '/vbaproject.bin')
            ) {
                return false;
            }
            $seenEntries[$normalizedName] = true;

            $totalUncompressedSize += (int) $entry['size'];
            if ($totalUncompressedSize > 100 * 1024 * 1024) {
                return false;
            }
        }

        return true;
    }

    private function hasWordDocumentContentType(ZipArchive $archive, int $contentTypesIndex): bool
    {
        $entry = $archive->statIndex($contentTypesIndex);
        if (! is_array($entry) || ($entry['size'] ?? 0) > 65536) {
            return false;
        }

        $contentTypes = $archive->getFromIndex($contentTypesIndex);

        return is_string($contentTypes)
            && str_contains(
                $contentTypes,
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml'
            );
    }

    private function startsWith(UploadedFile $file, string $signature): bool
    {
        $path = $file->getRealPath();

        if (! is_string($path)) {
            return false;
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        try {
            return fread($handle, strlen($signature)) === $signature;
        } finally {
            fclose($handle);
        }
    }
}
