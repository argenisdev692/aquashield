<?php

declare(strict_types=1);

namespace Modules\Portfolios\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Portfolios\Enums\PortfolioStatus;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\ProjectType;

/** One definition of the write contract shared by create, update and the gallery. */
final class PortfolioValidation
{
    /** Kilobytes. The upload is re-encoded, so this bounds the work, not the stored size. */
    private const int MAX_IMAGE_KB = 5120;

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

    /** @return array<string, array<int, mixed>> */
    public static function rules(bool $partial = false): array
    {
        return [
            'title' => [...($partial ? ['sometimes'] : []), 'bail', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'status' => ['sometimes', 'required', Rule::enum(PortfolioStatus::class)],
            'project_type_uuid' => ['sometimes', 'nullable', 'uuid', Rule::exists(ProjectType::class, 'uuid')->withoutTrashed()],
        ];
    }

    /**
     * The gallery upload. Declared client-side as `images[]`.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function imageRules(bool $required = false): array
    {
        return [
            'images' => [$required ? 'required' : 'sometimes', 'array', ...($required ? ['min:1'] : []), 'max:'.Portfolio::MAX_IMAGES],
            'images.*' => [
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:'.self::MAX_IMAGE_KB,
                'dimensions:min_width=32,min_height=32,max_width=4096,max_height=4096',
            ],
        ];
    }
}
