<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Image;

use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Shared\Domain\Exceptions\ImageDecodingException;
use Shared\Domain\Ports\ImageOptimizerPort;
use Throwable;

/**
 * ImageOptimizerPort over Intervention Image with the GD driver.
 *
 * GD decodes the whole bitmap in memory (a 4096 x 4096 image is about 64 MB), so
 * callers keep their own pixel and byte limits in validation. Those limits do not
 * know the PHP `memory_limit`, so the optimizer also reads the pixel count from
 * the header and refuses an image that cannot fit in the memory left: a 422 for
 * the user, not a fatal out-of-memory error.
 */
final readonly class InterventionWebpOptimizer implements ImageOptimizerPort
{
    /** RGBA is 4 bytes a pixel; the bitmap and the encoder's working copy are both alive. */
    private const int BYTES_PER_PIXEL = 8;

    /**
     * @param int|null $memoryLimit bytes this process may use: `null` reads the PHP
     *                              `memory_limit`, a negative number means unlimited
     */
    public function __construct(private ?int $memoryLimit = null) {}

    public function toWebp(string $binary, int $quality = 85): string
    {
        try {
            $this->assertFitsInMemory($binary);

            return (string) ImageManager::usingDriver(GdDriver::class)
                ->decodeBinary($binary)
                ->encodeUsingFormat(Format::WEBP, quality: clamp($quality, 1, 100), strip: true);
        } catch (ImageDecodingException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            // The cause stays attached for the report; the message never carries input.
            throw ImageDecodingException::unreadable($exception);
        }
    }

    /**
     * @throws ImageDecodingException when the pixels need more than the memory left
     */
    private function assertFitsInMemory(string $binary): void
    {
        $limit = $this->memoryLimit ?? self::iniLimit();

        if ($limit < 0) {
            return;
        }

        $size = getimagesizefromstring($binary);

        // Not an image the header probe understands: the decoder reports that itself.
        if ($size === false) {
            return;
        }

        if ($limit - memory_get_usage() < $size[0] * $size[1] * self::BYTES_PER_PIXEL) {
            throw ImageDecodingException::tooLarge();
        }
    }

    /** The `memory_limit` ini value in bytes; `-1` is unlimited. */
    private static function iniLimit(): int
    {
        $raw = trim((string) ini_get('memory_limit'));

        if ($raw === '' || $raw === '-1') {
            return -1;
        }

        $number = (int) $raw;

        return match (strtolower(substr($raw, -1))) {
            'g' => $number << 30,
            'm' => $number << 20,
            'k' => $number << 10,
            default => $number,
        };
    }
}
