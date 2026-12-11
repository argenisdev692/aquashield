<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * Checks that the bytes are what the extension claims. A MIME guess is not
 * enough: a DOCX is a zip, and any zip renamed to `.docx` guesses close to it.
 * Nothing is extracted, so a zip bomb has no effect here. HTML must be inert and
 * self-contained, because the server renders it.
 */
final readonly class TemplateDocumentFile implements ValidationRule
{
    private const string PDF_SIGNATURE = '%PDF-';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $valid = $value instanceof UploadedFile && $value->isValid() && match (strtolower($value->getClientOriginalExtension())) {
            'pdf' => $this->isPdf((string) $value->getRealPath()),
            'docx' => $this->isDocx((string) $value->getRealPath()),
            'html' => $this->isHtml((string) $value->getRealPath()),
            default => false,
        };

        if (! $valid) {
            $fail('The :attribute must be a PDF, a DOCX without macros, or a self-contained HTML page without scripts.');
        }
    }

    private function isPdf(string $path): bool
    {
        return file_get_contents($path, length: strlen(self::PDF_SIGNATURE)) === self::PDF_SIGNATURE;
    }

    private function isHtml(string $path): bool
    {
        return (new InertHtml)->accepts((string) file_get_contents($path));
    }

    private function isDocx(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            return $zip->locateName('[Content_Types].xml') !== false
                && $zip->locateName('word/document.xml') !== false
                && $zip->locateName('word/vbaProject.bin') === false;
        } finally {
            $zip->close();
        }
    }
}
