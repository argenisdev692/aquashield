<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Support;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Models\ScopeSheetZone;
use Shared\Domain\Exceptions\ImageDecodingException;
use Shared\Domain\Ports\ImageOptimizerPort;
use Shared\Domain\Ports\PrivateStoragePort;
use Throwable;

/**
 * The only door between a scope sheet photo and the private store. A photo of a
 * client's home is re-encoded to WebP, which drops its GPS position, and leaves
 * only through a short-lived link or inside the PDF.
 */
final readonly class ScopeSheetPhotoStorage
{
    private const int LINK_MINUTES = 15;

    /** How long one link is handed out again; shorter than the link itself lasts. */
    private const int REUSE_SECONDS = 600;

    /** The longest edge of a photo inside the PDF, in pixels. */
    private const int PRINT_EDGE = 900;

    private const int PRINT_QUALITY = 75;

    public function __construct(
        private PrivateStoragePort $storage,
        private ImageOptimizerPort $optimizer,
    ) {}

    /**
     * Stores every file, or none: a failure removes what was already written.
     *
     * @param list<UploadedFile> $files
     * @return list<string> object keys, in the order of the files
     */
    public function storeAll(string $sheetUuid, array $files): array
    {
        $paths = [];

        try {
            foreach ($files as $file) {
                $paths[] = $this->store($sheetUuid, $file);
            }
        } catch (Throwable $exception) {
            $this->forget($paths);

            throw $exception;
        }

        return $paths;
    }

    /**
     * Short-lived links to every photo of a sheet. The same link is handed out
     * within one 10 minute window, so a screen that saves or polls does not make
     * the browser download every photo again. Access is checked by the caller on
     * each request; only the signing is reused.
     *
     * @param ScopeSheet $sheet with `loadContents()`
     * @return Closure(string): string the link of one of its photo paths
     */
    public function linksFor(ScopeSheet $sheet): Closure
    {
        $now = CarbonImmutable::now();
        $key = 'scope-sheets:links:'.$sheet->uuid.':'.intdiv($now->getTimestamp(), self::REUSE_SECONDS);
        $cached = Cache::get($key);
        $links = is_array($cached) ? $cached : [];

        $paths = [
            ...$sheet->presentationPhotos->pluck('photo_path')->all(),
            ...$sheet->zones->flatMap(static fn (ScopeSheetZone $area) => $area->photos->pluck('photo_path'))->all(),
        ];
        $missing = array_diff($paths, array_keys($links));

        foreach ($missing as $path) {
            $links[$path] = $this->storage->temporaryUrl($path, $now->addMinutes(self::LINK_MINUTES));
        }

        if ($missing !== []) {
            Cache::put($key, $links, self::REUSE_SECONDS);
        }

        return static fn (string $path): string => (string) $links[$path];
    }

    /**
     * The photo as the PDF embeds it: a small JPEG, which dompdf takes as it is.
     *
     * @return array{src: string, width: int, height: int}
     */
    public function printable(string $path): array
    {
        $copy = (string) tempnam(sys_get_temp_dir(), 'ssp');

        try {
            $this->storage->copyToLocal($path, $copy);
            $image = ImageManager::usingDriver(GdDriver::class)
                ->decodeBinary((string) file_get_contents($copy))
                ->scaleDown(self::PRINT_EDGE, self::PRINT_EDGE);
            $jpeg = (string) $image->encodeUsingFormat(Format::JPEG, quality: self::PRINT_QUALITY, strip: true);

            return [
                'src' => 'data:image/jpeg;base64,'.base64_encode($jpeg),
                'width' => $image->width(),
                'height' => $image->height(),
            ];
        } finally {
            @unlink($copy);
        }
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
                    logger()->warning('scope_sheets.object_delete_failed', ['object' => $path]);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    private function store(string $sheetUuid, UploadedFile $file): string
    {
        try {
            $webp = $this->optimizer->toWebp((string) $file->getContent(), 82);
        } catch (ImageDecodingException $exception) {
            report($exception);

            throw ValidationException::withMessages(['photos' => 'A photo could not be read. Choose another one.']);
        }

        return $this->storage->put('scope-sheets/'.$sheetUuid.'/photos/'.Str::uuid7().'.webp', $webp);
    }
}
