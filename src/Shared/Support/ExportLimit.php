<?php

declare(strict_types=1);

namespace Shared\Support;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Per-format export ceilings.
 *
 * CSV/XLSX stream through `simple-excel`, so 10 000 rows stay memory-flat.
 * PDF is rendered in-request by dompdf, whose memory grows faster than the row
 * count: the eight-column customer list peaked at 174 MB for 250 rows, 290 MB
 * for 500 and over 1 GB for 2 000 (measured 2026-12-16). The ceiling stays
 * under a 256 MB limit; raise it only with a new measurement.
 *
 * A view that splits its rows into short tables (`exports.pdf.chunked-table`)
 * costs far less and may pass `PDF_CHUNKED`: 500 rows peaked at 166 MB.
 */
final class ExportLimit
{
    public const int TABULAR = 10_000;

    public const int PDF = 250;

    public const int PDF_CHUNKED = 500;

    public static function for(string $format): int
    {
        return $format === 'pdf' ? self::PDF : self::TABULAR;
    }

    /**
     * Return the format ceiling or abort with a 422 before any row is streamed.
     * Keeping the decision here makes the cap testable without a ten-thousand
     * row fixture.
     */
    public static function ensureWithin(int $rows, string $format, int $pdfLimit = self::PDF): int
    {
        $limit = $format === 'pdf' ? $pdfLimit : self::for($format);

        if ($rows > $limit) {
            throw new HttpException(
                422,
                'The '.$format.' export is limited to '.$limit.' rows. Narrow the filters.',
            );
        }

        return $limit;
    }
}
