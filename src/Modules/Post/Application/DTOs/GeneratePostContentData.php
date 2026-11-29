<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Modules\Post\Domain\Enums\PostImageMode;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class GeneratePostContentData extends Data
{
    public function __construct(
        public string $topic,
        public string $provider,
        public string $model,
        public ?string $angle = null,
        public ?string $keyTrend = null,
        public PostImageMode $imageMode = PostImageMode::Full,
    ) {}

    /** @return array<string, array<int, string>> */
    public static function rules(): array
    {
        return [
            'topic' => ['required', 'string', 'max:255'],
            'angle' => ['nullable', 'string', 'max:500'],
            'key_trend' => ['nullable', 'string', 'max:255'],
            'image_mode' => ['nullable', 'string', 'in:full,base,none'],
        ];
    }
}
