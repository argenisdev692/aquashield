<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Storage;

use RuntimeException;
use Shared\Domain\Ports\PrivateStoragePort;

/**
 * The `r2_private` disk. It refuses to start without a bucket of its own: falling
 * back to the public one would publish client documents.
 */
final readonly class R2PrivateStorageAdapter extends R2StorageAdapter implements PrivateStoragePort
{
    private const string DISK = 'r2_private';

    public function __construct()
    {
        $bucket = (string) config('filesystems.disks.'.self::DISK.'.bucket');

        if ($bucket === '' || $bucket === (string) config('filesystems.disks.r2.bucket')) {
            throw new RuntimeException('Set R2_PRIVATE_BUCKET to a bucket without public access, different from R2_BUCKET.');
        }

        parent::__construct(self::DISK);
    }
}
