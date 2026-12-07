<?php

declare(strict_types=1);

namespace Modules\Portfolios\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\ServiceCategories\Models\ServiceCategory;

/** One definition of the write contract shared by create and update. */
final class ProjectTypeValidation
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        if (is_string($input['title'] ?? null)) {
            $input['title'] = Str::squish($input['title']);
        }

        return $input;
    }

    /**
     * @param string|null $uuid the record being updated, excluded from the title check
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?string $uuid = null, bool $partial = false): array
    {
        $required = [...($partial ? ['sometimes'] : []), 'bail', 'required'];

        return [
            'service_category_uuid' => [...$required, 'uuid', Rule::exists(ServiceCategory::class, 'uuid')->withoutTrashed()],
            'title' => [...$required, 'string', 'max:255', new UniqueProjectTypeTitle($uuid)],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
