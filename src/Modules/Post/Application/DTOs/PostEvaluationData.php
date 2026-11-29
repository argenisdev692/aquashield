<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class PostEvaluationData extends Data
{
    /**
     * @param array<string, int> $scores
     * @param array<string, string> $explanations
     * @param array{experience_signals: list<string>, expertise_signals: list<string>, authoritativeness_signals: list<string>, trustworthiness_signals: list<string>} $eeatAnalysis
     * @param list<string> $optimizationSuggestions
     */
    public function __construct(
        public array $scores,
        public array $explanations,
        public array $eeatAnalysis,
        public int $aiDetectionRisk,
        public array $optimizationSuggestions,
        public bool $allScoresPass,
        public int $overallAverage,
        public string $evaluatorProvider,
    ) {}
}
