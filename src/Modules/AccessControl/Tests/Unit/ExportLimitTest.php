<?php

declare(strict_types=1);

use Shared\Support\ExportLimit;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('caps PDF lower than the streamed tabular formats', function (): void {
    expect(ExportLimit::for('pdf'))->toBe(250)
        ->and(ExportLimit::for('csv'))->toBe(10_000)
        ->and(ExportLimit::for('xlsx'))->toBe(10_000);
});

it('returns the ceiling at the boundary and rejects one row above it', function (): void {
    expect(ExportLimit::ensureWithin(10_000, 'csv'))->toBe(10_000)
        ->and(ExportLimit::ensureWithin(250, 'pdf'))->toBe(250);

    expect(fn () => ExportLimit::ensureWithin(10_001, 'csv'))
        ->toThrow(HttpException::class, 'The csv export is limited to 10000 rows.');

    expect(fn () => ExportLimit::ensureWithin(251, 'pdf'))
        ->toThrow(HttpException::class, 'The pdf export is limited to 250 rows.');
});

it('lets an export with a lighter PDF layout use its own ceiling', function (): void {
    expect(ExportLimit::ensureWithin(500, 'pdf', ExportLimit::PDF_CHUNKED))->toBe(500)
        // A PDF ceiling only: the streamed formats keep theirs.
        ->and(ExportLimit::ensureWithin(10_000, 'csv', ExportLimit::PDF_CHUNKED))->toBe(10_000);

    expect(fn () => ExportLimit::ensureWithin(501, 'pdf', ExportLimit::PDF_CHUNKED))
        ->toThrow(HttpException::class, 'The pdf export is limited to 500 rows.');
});
