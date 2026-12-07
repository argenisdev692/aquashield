<?php

declare(strict_types=1);

namespace Modules\Portfolios\Actions;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\ProjectType;
use Modules\Portfolios\Support\PortfolioImageStorage;
use Throwable;

/**
 * Creates or updates a portfolio, and on create stores its first images. The
 * project type is checked and held until the commit, and the portfolio, its
 * images and their audit entries are written together (this relies on the
 * activity log buffer staying off). Objects are written before the transaction,
 * so no storage call holds a row lock, and removed again if it fails.
 */
final readonly class SavePortfolioAction
{
    public function __construct(private PortfolioImageStorage $images) {}

    /**
     * @param array<string, mixed> $attributes validated input; `project_type_uuid` may be
     *                                         null to clear the type
     * @param int $actorId who adds the record; ignored on update
     * @param string|null $uuid the portfolio to update, null to create one
     * @param list<UploadedFile> $images validated uploads, appended to the gallery
     */
    public function execute(array $attributes, int $actorId, ?string $uuid = null, array $images = []): Portfolio
    {
        $paths = $this->images->storeAll($images);

        try {
            // The model is built inside the closure: a deadlock retry must not reuse
            // one that already believes it was written.
            return DB::transaction(static function () use ($attributes, $actorId, $uuid, $paths): Portfolio {
                $portfolio = $uuid === null
                    ? new Portfolio
                    : Portfolio::query()->where('uuid', $uuid)->lockForUpdate()->firstOrFail();

                if (array_key_exists('project_type_uuid', $attributes)) {
                    $portfolio->project_type_id = self::projectTypeId($attributes['project_type_uuid']);
                }

                if ($uuid === null) {
                    // Server-owned: never mass assignable, never read from the payload.
                    $portfolio->user_id = $actorId;
                }

                // `project_type_uuid` is not a column: it was translated above.
                unset($attributes['project_type_uuid']);
                $portfolio->fill($attributes)->save();
                $portfolio->appendImages($paths);

                return $portfolio;
            }, attempts: 3);
        } catch (Throwable $exception) {
            $this->images->forget($paths);

            throw $exception;
        }
    }

    private static function projectTypeId(mixed $uuid): ?int
    {
        if ($uuid === null) {
            return null;
        }

        $type = ProjectType::query()->where('uuid', $uuid)->sharedLock()->first(['id']);

        if ($type === null) {
            throw ValidationException::withMessages(['project_type_uuid' => 'This project type is not available.']);
        }

        return $type->id;
    }
}
