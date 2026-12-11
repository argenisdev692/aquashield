<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\EsxFiles\Data\EsxFileLinkData;
use Shared\Domain\Ports\PrivateStoragePort;
use Throwable;

/**
 * The only door between an estimate and the object store. Estimates hold the
 * insured's personal data: private, and out only through a short signed link.
 */
final readonly class EsxFileStorage
{
    private const int LINK_MINUTES = 5;

    public function __construct(private PrivateStoragePort $storage) {}

    /**
     * Streams the upload from disk under a key the server generates.
     *
     * @return string the object key
     */
    public function store(UploadedFile $file): string
    {
        return $this->storage->putFromPath(
            'esx-files/'.Str::uuid7().'/estimate.esx',
            (string) $file->getRealPath(),
            'private',
        );
    }

    public function link(string $path, string $fileName): EsxFileLinkData
    {
        $expiresAt = CarbonImmutable::now()->addMinutes(self::LINK_MINUTES);

        return new EsxFileLinkData(
            url: $this->storage->temporaryUrl($path, $expiresAt, EsxFileName::downloadName($fileName)),
            expiresAt: $expiresAt->toIso8601String(),
        );
    }

    /**
     * Best effort, after the database decided: an orphaned object must not turn
     * a committed write into a false failure.
     */
    public function forget(string $path): void
    {
        try {
            if (! $this->storage->delete($path)) {
                logger()->warning('esx_files.file_delete_failed', ['file' => $path]);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
