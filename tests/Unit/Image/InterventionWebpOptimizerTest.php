<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Shared\Domain\Exceptions\ImageDecodingException;
use Shared\Domain\Ports\ImageOptimizerPort;
use Shared\Infrastructure\Image\InterventionWebpOptimizer;
use Tests\TestCase;

uses(TestCase::class);

it('is the adapter the container gives for the port', function (): void {
    expect(app(ImageOptimizerPort::class))->toBeInstanceOf(InterventionWebpOptimizer::class);
});

it('re-encodes a raster image to WebP', function (string $name): void {
    $binary = UploadedFile::fake()->image($name, 120, 80)->getContent();

    $webp = app(ImageOptimizerPort::class)->toWebp($binary);

    expect(substr($webp, 0, 4))->toBe('RIFF')
        ->and(substr($webp, 8, 4))->toBe('WEBP');
})->with(['a png' => 'photo.png', 'a jpeg' => 'photo.jpg']);

it('passes the quality through: a lower one is smaller on a detailed image', function (): void {
    // A flat fake image weighs the same at any quality, so draw noise.
    $canvas = imagecreatetruecolor(160, 160);
    mt_srand(7);

    for ($x = 0; $x < 160; $x++) {
        for ($y = 0; $y < 160; $y++) {
            imagesetpixel($canvas, $x, $y, (int) imagecolorallocate($canvas, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }
    }

    ob_start();
    imagepng($canvas);
    $binary = (string) ob_get_clean();
    $optimizer = app(ImageOptimizerPort::class);

    expect(strlen($optimizer->toWebp($binary, 20)))->toBeLessThan(strlen($optimizer->toWebp($binary, 95)));
});

it('clamps a quality outside 1 to 100 instead of failing', function (int $quality): void {
    $binary = UploadedFile::fake()->image('photo.png', 60, 60)->getContent();

    expect(substr(app(ImageOptimizerPort::class)->toWebp($binary, $quality), 0, 4))->toBe('RIFF');
})->with([0, -5, 101, 500]);

it('refuses bytes that are not an image, and does not echo them', function (string $bytes): void {
    expect(fn () => app(ImageOptimizerPort::class)->toWebp($bytes))
        ->toThrow(ImageDecodingException::class, 'The image could not be decoded safely.');
})->with([
    'empty' => '',
    'text' => 'not an image at all',
    'php' => '<?php system($_GET["c"]);',
    'truncated png' => "\x89PNG\r\n\x1a\n\x00\x00",
]);

it('refuses an image whose pixels cannot fit in the memory left, before decoding it', function (): void {
    $binary = UploadedFile::fake()->image('big.png', 400, 400)->getContent();
    $optimizer = new InterventionWebpOptimizer(memoryLimit: 1_000_000);

    expect(fn () => $optimizer->toWebp($binary))
        ->toThrow(ImageDecodingException::class, 'The image is too large to process on this server.');
});

it('lets an image through when it fits, or when memory is unlimited', function (int $limit): void {
    $binary = UploadedFile::fake()->image('photo.png', 120, 80)->getContent();

    expect(substr((new InterventionWebpOptimizer(memoryLimit: $limit))->toWebp($binary), 0, 4))->toBe('RIFF');
})->with(['plenty' => 1_073_741_824, 'unlimited' => -1]);
