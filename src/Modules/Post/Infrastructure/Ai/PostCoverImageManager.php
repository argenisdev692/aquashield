<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Ai;

use Finfo;
use Illuminate\Support\Facades\Log;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use InvalidArgumentException;
use Modules\Post\Application\Ports\PostCoverImageManagerPort;
use Shared\Domain\Ports\StoragePort;
use SplFileInfo;
use Throwable;

final readonly class PostCoverImageManager implements PostCoverImageManagerPort
{
    private const int MAX_BYTES = 4 * 1024 * 1024;

    /** @var list<string> */
    private const array ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(private StoragePort $storage) {}

    public function storeUpload(string $postUuid, SplFileInfo $file): string
    {
        if (! $file->isFile() || $file->getSize() > self::MAX_BYTES) {
            throw new InvalidArgumentException('The cover image must be a file no larger than 4 MB.');
        }

        $mime = (new Finfo(FILEINFO_MIME_TYPE))->file($file->getPathname());

        if (! is_string($mime) || ! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new InvalidArgumentException('The cover image must be JPEG, PNG, or WebP.');
        }

        try {
            $image = ImageManager::usingDriver(GdDriver::class)
                ->decodeSplFileInfo($file)
                ->cover(1600, 900);
            $encoded = $image->encodeUsingFormat(Format::WEBP, quality: 90, strip: true)->toString();
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('The cover image could not be processed.', 0, $exception);
        }

        return $this->storage->put("posts/{$postUuid}/cover.webp", $encoded, 'public');
    }

    public function delete(string $path): void
    {
        try {
            $this->storage->delete($path);
        } catch (Throwable $exception) {
            Log::warning('post.cover_delete_failed', [
                'path' => $path,
                'exception' => $exception::class,
            ]);
        }
    }

    public function assertManagedPath(string $path): void
    {
        if (! preg_match('#^posts/(?:ai/[A-Za-z0-9-]+/cover\.webp|[0-9a-fA-F-]{36}/cover\.webp)$#', $path)) {
            throw new InvalidArgumentException('The cover image reference is not a managed post asset.');
        }
    }

    public function publicUrl(string $path): string
    {
        $this->assertManagedPath($path);

        return $this->storage->publicUrl($path);
    }
}
