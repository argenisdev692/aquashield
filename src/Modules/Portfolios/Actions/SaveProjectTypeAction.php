<?php

declare(strict_types=1);

namespace Modules\Portfolios\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Portfolios\Models\ProjectType;
use Modules\ServiceCategories\Models\ServiceCategory;

/**
 * Creates or updates a project type. The service category is checked and held
 * until the commit, and the row and its audit entry are written together (this
 * relies on the activity log buffer staying off).
 */
final readonly class SaveProjectTypeAction
{
    /**
     * @param array<string, mixed> $attributes validated input; `service_category_uuid` is
     *                                         required when creating
     * @param int $actorId who adds the record; ignored on update
     * @param string|null $uuid the project type to update, null to create one
     */
    public function execute(array $attributes, int $actorId, ?string $uuid = null): ProjectType
    {
        try {
            // The model is built inside the closure: a deadlock retry must not reuse
            // one that already believes it was written.
            return DB::transaction(static function () use ($attributes, $actorId, $uuid): ProjectType {
                $type = $uuid === null
                    ? new ProjectType
                    : ProjectType::query()->where('uuid', $uuid)->lockForUpdate()->firstOrFail();

                if (array_key_exists('service_category_uuid', $attributes)) {
                    $category = ServiceCategory::query()
                        ->where('uuid', $attributes['service_category_uuid'])
                        ->sharedLock()
                        ->first(['id']);

                    if ($category === null) {
                        throw ValidationException::withMessages(['service_category_uuid' => 'This service category is not available.']);
                    }

                    $type->service_category_id = $category->id;
                }

                if ($uuid === null) {
                    // Server-owned: never mass assignable, never read from the payload.
                    $type->user_id = $actorId;
                }

                // `service_category_uuid` is not a column: it was translated above.
                unset($attributes['service_category_uuid']);
                $type->fill($attributes)->save();

                return $type;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            // The validation rule ran before a concurrent write took the title.
            throw ValidationException::withMessages(['title' => 'This title is already in use in this service category.']);
        }
    }
}
