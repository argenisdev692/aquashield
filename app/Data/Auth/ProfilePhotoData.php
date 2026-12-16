<?php

declare(strict_types=1);

namespace App\Data\Auth;

use Illuminate\Http\Request;
use Shared\Domain\Ports\StoragePort;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

#[MapOutputName(SnakeCaseMapper::class)]
final class ProfilePhotoData extends Data
{
    /** A photo of a person is private: served by a link that expires. */
    private const int URL_MINUTES = 15;

    public function __construct(
        public readonly ?string $profilePhotoUrl,
    ) {}

    public static function urlFor(?string $path, StoragePort $storage): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        try {
            return $storage->temporaryUrl($path, now()->addMinutes(self::URL_MINUTES));
        } catch (Throwable) {
            // A storage outage must not turn a page into a 500; the shell
            // falls back to initials.
            return null;
        }
    }

    /** Spatie answers 201 to any POST; replacing a photo creates no resource. */
    protected function calculateResponseStatus(Request $request): int
    {
        return Response::HTTP_OK;
    }
}
