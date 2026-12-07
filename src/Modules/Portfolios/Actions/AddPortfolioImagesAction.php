<?php

declare(strict_types=1);

namespace Modules\Portfolios\Actions;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Support\PortfolioImageStorage;
use Throwable;

/**
 * Appends uploads to the gallery of an active portfolio. The cheap count check
 * saves the upload work of a request that cannot fit; the check under the row
 * lock is the one that holds.
 */
final readonly class AddPortfolioImagesAction
{
    public function __construct(private PortfolioImageStorage $images) {}

    /** @param list<UploadedFile> $files validated uploads */
    public function execute(string $uuid, array $files): void
    {
        $current = Portfolio::query()->where('uuid', $uuid)->firstOrFail()->images()->reorder()->count();

        if ($current + count($files) > Portfolio::MAX_IMAGES) {
            throw ValidationException::withMessages([
                'images' => 'A portfolio holds at most '.Portfolio::MAX_IMAGES.' images.',
            ]);
        }

        $paths = $this->images->storeAll($files);

        try {
            DB::transaction(static function () use ($uuid, $paths): void {
                Portfolio::query()->where('uuid', $uuid)->lockForUpdate()->firstOrFail()->appendImages($paths);
            }, attempts: 3);
        } catch (Throwable $exception) {
            $this->images->forget($paths);

            throw $exception;
        }
    }
}
