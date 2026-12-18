<?php

declare(strict_types=1);

namespace Modules\Claims\Support;

use Shared\Domain\Ports\PrivateStoragePort;

/** The generated PDF files of claims, in the private store. */
final readonly class ClaimDocuments
{
    public function __construct(private PrivateStoragePort $storage) {}

    /** The whole file, through a temporary copy that is always removed. */
    public function read(string $path): string
    {
        $copy = (string) tempnam(sys_get_temp_dir(), 'clm');

        try {
            $this->storage->copyToLocal($path, $copy);

            return (string) file_get_contents($copy);
        } finally {
            @unlink($copy);
        }
    }
}
