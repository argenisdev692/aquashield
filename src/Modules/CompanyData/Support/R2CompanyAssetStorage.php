<?php

declare(strict_types=1);

namespace Modules\CompanyData\Support;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use LogicException;
use Modules\CompanyData\Enums\CompanyAsset;
use Shared\Domain\Ports\CompanyBrandingPort;
use Shared\Domain\Ports\PrivateStoragePort;
use Shared\Domain\Ports\StoragePort;
use SplFileInfo;
use Throwable;

/**
 * Cloudflare R2 adapter for the company brand assets.
 *
 * Every upload is decoded and re-encoded before it is stored: that is what
 * strips EXIF/GPS payloads, normalises the format and kills a polyglot file
 * that is a valid image *and* a valid script. The declared MIME type is
 * therefore irrelevant — only bytes GD can decode survive.
 *
 * Logos live in the public bucket. The signature lives in the private one: R2
 * ignores object visibility, so only the bucket keeps it from being read.
 */
final class R2CompanyAssetStorage
{
    /** Retina-safe: wider than any header/footer slot renders. */
    private const int MAX_WIDTH = 1600;

    /** OWASP §8: private objects are reached through a 15-minute signed URL. */
    private const int SIGNED_URL_MINUTES = 15;

    public function __construct(
        private readonly StoragePort $storage,
        private readonly CompanyBrandingPort $branding,
        private readonly Container $container,
    ) {}

    public function store(CompanyAsset $asset, string $companyUuid, SplFileInfo $file): string
    {
        try {
            $image = ImageManager::usingDriver(GdDriver::class)
                ->decodeSplFileInfo($file)
                ->scaleDown(width: self::MAX_WIDTH);

            $encoded = $asset === CompanyAsset::SIGNATURE
                ? $image->encodeUsingFormat(Format::PNG, strip: true)
                : $image->encodeUsingFormat(Format::WEBP, quality: 90, strip: true);
        } catch (Throwable $exception) {
            throw new CompanyAssetProcessingException(
                'The image could not be processed.',
                previous: $exception,
            );
        }

        $key = sprintf(
            'company/%s/%s-%s.%s',
            $companyUuid,
            $asset->value,
            Str::lower((string) Str::ulid()),
            $asset->extension(),
        );

        return $this->bucket($asset)->put(
            $key,
            $encoded->toString(),
            $asset->isPrivate() ? 'private' : 'public',
        );
    }

    public function url(CompanyAsset $asset, ?string $key): ?string
    {
        if ($asset === CompanyAsset::SIGNATURE) {
            if ($key === null || $key === '') {
                return null;
            }

            try {
                return $this->bucket($asset)->temporaryUrl($key, now()->addMinutes(self::SIGNED_URL_MINUTES));
            } catch (Throwable) {
                // Storage unreachable: the page shows "no signature on file"
                // rather than a broken image, and the next render retries.
                return null;
            }
        }

        return $this->branding->logoUrl($key, $this->logoFallback($asset));
    }

    public function forget(CompanyAsset $asset, ?string $key): void
    {
        if ($key === null || $key === '' || str_starts_with($key, 'img/') || self::isAbsoluteUrl($key)) {
            return;
        }

        try {
            $this->bucket($asset)->delete($key);
        } catch (Throwable) {
            // A failed cleanup must not roll back a save that already points at
            // the new object. Orphans are best-effort debt and can be reconciled
            // by a storage lifecycle policy.
        }
    }

    /** Resolved on use: logos keep working on an install without a private bucket. */
    private function bucket(CompanyAsset $asset): StoragePort
    {
        return $asset->isPrivate() ? $this->container->make(PrivateStoragePort::class) : $this->storage;
    }

    private function logoFallback(CompanyAsset $asset): string
    {
        return match ($asset) {
            CompanyAsset::LOGO => $this->branding->fallbackLogo(),
            CompanyAsset::LOGO_WHITE => $this->branding->fallbackLogoWhite(),
            CompanyAsset::MARK => $this->branding->fallbackMark(),
            CompanyAsset::SIGNATURE => throw new LogicException('A signature has no bundled fallback.'),
        };
    }

    private static function isAbsoluteUrl(string $key): bool
    {
        return str_starts_with($key, 'http://') || str_starts_with($key, 'https://');
    }
}
