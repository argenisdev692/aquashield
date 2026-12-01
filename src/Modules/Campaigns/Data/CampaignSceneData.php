<?php

declare(strict_types=1);

namespace Modules\Campaigns\Data;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class CampaignSceneData extends Data
{
    public function __construct(
        public int $duration,
        public string $voiceover,
        public string $visualDescription,
        public string $imagePrompt,
        public string $videoPrompt,
        public ?string $onScreenText = null,
        public ?string $transition = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'duration' => ['required', 'integer', 'min:1', 'max:30'],
            'voiceover' => ['required', 'string', 'max:2000'],
            'visual_description' => ['required', 'string', 'max:2000'],
            'image_prompt' => ['required', 'string', 'max:2000'],
            'video_prompt' => ['required', 'string', 'max:2000'],
            'on_screen_text' => ['nullable', 'string', 'max:200'],
            'transition' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        return [
            'duration' => $this->duration,
            'voiceover' => $this->voiceover,
            'visual_description' => $this->visualDescription,
            'image_prompt' => $this->imagePrompt,
            'video_prompt' => $this->videoPrompt,
            'on_screen_text' => $this->onScreenText,
            'transition' => $this->transition,
        ];
    }
}
