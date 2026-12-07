<?php

namespace Tests\Unit;

use App\Rules\SupportedDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class SupportedDocumentTest extends TestCase
{
    public function test_it_accepts_a_legacy_word_document_even_when_php_reports_a_generic_mime_type(): void
    {
        $document = UploadedFile::fake()->createWithContent(
            'thesis.doc',
            "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 32),
        );

        $validator = Validator::make(
            ['document' => $document],
            ['document' => [new SupportedDocument]],
        );

        $this->assertTrue($validator->passes());
    }

    public function test_it_rejects_a_non_word_file_named_with_a_doc_extension(): void
    {
        $document = UploadedFile::fake()->createWithContent('thesis.doc', '<html>Not a Word document</html>');

        $validator = Validator::make(
            ['document' => $document],
            ['document' => [new SupportedDocument]],
        );

        $this->assertFalse($validator->passes());
    }

    public function test_it_rejects_a_non_pdf_file_named_with_a_pdf_extension(): void
    {
        $document = UploadedFile::fake()->createWithContent('report.pdf', '<html>Not a PDF document</html>');

        $validator = Validator::make(
            ['document' => $document],
            ['document' => [new SupportedDocument]],
        );

        $this->assertFalse($validator->passes());
    }
}
