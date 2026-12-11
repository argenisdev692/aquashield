<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * An `.esx` is a zip holding the estimate XML: `XACTDOC.ZIPXML` as Xactimate
 * exports it, or plain `XACTDOC.XML`. The entry is only looked up, never
 * extracted, so a zip bomb has no effect here.
 */
final readonly class EsxDocumentFile implements ValidationRule
{
    private const string ZIP_SIGNATURE = "PK\x03\x04";

    private const array ESTIMATE_ENTRIES = ['XACTDOC.ZIPXML', 'XACTDOC.XML'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid() || ! $this->isEstimate((string) $value->getRealPath())) {
            $fail('The :attribute must be an Xactimate ESX estimate.');
        }
    }

    private function isEstimate(string $path): bool
    {
        if (file_get_contents($path, length: strlen(self::ZIP_SIGNATURE)) !== self::ZIP_SIGNATURE) {
            return false;
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            return array_any(
                self::ESTIMATE_ENTRIES,
                static fn (string $entry): bool => $zip->locateName($entry, ZipArchive::FL_NOCASE | ZipArchive::FL_NODIR) !== false,
            );
        } finally {
            $zip->close();
        }
    }
}
