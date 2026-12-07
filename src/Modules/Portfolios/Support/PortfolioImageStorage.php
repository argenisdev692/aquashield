<?php

declare(strict_types=1);

namespace Modules\Portfolios\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Shared\Domain\Exceptions\ImageDecodingException;
use Shared\Domain\Ports\ImageOptimizerPort;
use Shared\Domain\Ports\StoragePort;
use Throwable;

/**
 * The only door between a gallery upload and the object store. Every upload is
 * re-encoded to WebP by the optimizer, which drops metadata and anything that
 * is not really an image. Portfolio images are public marketing content: public
 * visibility, permanent URL.
 */
final readonly class PortfolioImageStorage
{
    public function __construct(
        private StoragePort $storage,
        private ImageOptimizerPort $optimizer,
    ) {}

    /** @return string the object key */
    public function store(UploadedFile $file): string
    {
        try {
            $webp = $this->optimizer->toWebp($file->getContent());
        } catch (ImageDecodingException $exception) {
            report($exception);

            throw ValidationException::withMessages(['images' => 'An image could not be decoded safely.']);
        }

        return $this->storage->put('portfolios/'.Str::uuid7().'.webp', $webp, 'public');
    }

    /**
     * Stores every file, or none: a failure removes what was already written.
     *
     * @param list<UploadedFile> $files
     * @return list<string> object keys, in the order of the files
     */
    public function storeAll(array $files): array
    {
        $paths = [];

        try {
            foreach ($files as $file) {
                $paths[] = $this->store($file);
            }
        } catch (Throwable $exception) {
            $this->forget($paths);

            throw $exception;
        }

        return $paths;
    }

    /**
     * Best effort, after the database decided: an orphaned object must not turn
     * a committed write into a false failure.
     *
     * @param list<string> $paths
     */
    public function forget(array $paths): void
    {
        foreach ($paths as $path) {
            try {
                if (! $this->storage->delete($path)) {
                    logger()->warning('portfolios.image_delete_failed', ['image' => $path]);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
