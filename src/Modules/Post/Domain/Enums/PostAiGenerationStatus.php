<?php

declare(strict_types=1);

namespace Modules\Post\Domain\Enums;

/**
 * Lifecycle of one background draft generation.
 *
 * Researching → Writing → Judging (repeated) → GeneratingImage → Completed.
 * A generation never publishes a post; completed output remains staff review.
 */
enum PostAiGenerationStatus: string
{
    case Draft = 'draft';
    case Queued = 'queued';
    case Researching = 'researching';
    case Writing = 'writing';
    case Judging = 'judging';
    case GeneratingImage = 'generating_image';
    case Completed = 'completed';
    case Failed = 'failed';

    #[\NoDiscard]
    public function isTerminal(): bool
    {
        return match ($this) {
            self::Completed, self::Failed => true,
            default => false,
        };
    }

    #[\NoDiscard]
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Preparing',
            self::Queued => 'Queued',
            self::Researching => 'Researching sources',
            self::Writing => 'Writing content',
            self::Judging => 'Quality review',
            self::GeneratingImage => 'Generating visual',
            self::Completed => 'Ready',
            self::Failed => 'Failed',
        };
    }
}
