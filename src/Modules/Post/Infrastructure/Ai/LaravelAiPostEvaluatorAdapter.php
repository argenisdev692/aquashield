<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Ai;

use Modules\Post\Application\DTOs\GeneratePostContentData;
use Modules\Post\Application\DTOs\PostContentDraftData;
use Modules\Post\Application\DTOs\PostEvaluationData;
use Modules\Post\Application\Ports\PostContentEvaluatorPort;
use Modules\Post\Domain\Enums\PostAiGenerationStatus;
use Modules\Post\Domain\Exceptions\PostGenerationUnavailableException;
use Modules\Post\Domain\Ports\PostGenerationProgressPort;
use Modules\Post\Domain\Services\PostContentQualityEvaluator;
use RuntimeException;
use Shared\Infrastructure\AI\PromptCache\CacheablePrompt;
use Shared\Infrastructure\AI\PromptCache\PromptCachingAIClient;
use Shared\Infrastructure\AI\PromptCache\PromptLayer;
use Shared\Infrastructure\Resilience\CircuitBreaker\CircuitBreakerOpenException;

final readonly class LaravelAiPostEvaluatorAdapter implements PostContentEvaluatorPort
{
    public function __construct(
        private PromptCachingAIClient $ai,
        private PostContentQualityEvaluator $evaluator,
        private PostGenerationProgressPort $progress,
    ) {}

    public function evaluate(
        ?string $generationUuid,
        PostContentDraftData $draft,
        GeneratePostContentData $data,
        int $iteration = 1,
    ): PostEvaluationData {
        $this->progress->report(
            $generationUuid,
            PostAiGenerationStatus::Judging,
            "Iteration {$iteration}: independent quality review…",
            $this->scoringProgress($iteration),
            $iteration,
        );

        $provider = (string) config('ai.post.evaluation_provider', 'openai');
        $model = (string) config('ai.post.evaluation_model', 'gpt-4o');

        if ($provider === $data->provider) {
            throw new RuntimeException('The evaluator provider must differ from the writing provider.');
        }

        try {
            $response = $this->ai->generateStructured(
                EvaluatePostContentAgent::class,
                $this->buildEvaluationPrompt($draft, $data),
                $provider,
                $model,
                (int) config('ai.post.timeout', 120),
            );
        } catch (CircuitBreakerOpenException $exception) {
            throw PostGenerationUnavailableException::forService($provider, $exception);
        }

        $rawScores = (array) ($response['scores'] ?? []);
        $scores = [];
        $explanations = [];

        foreach (array_keys(PostContentQualityEvaluator::THRESHOLDS) as $key) {
            $raw = (array) ($rawScores[$key] ?? ['value' => 0, 'explanation' => 'No score returned.']);
            $scores[$key] = (int) ($raw['value'] ?? 0);
            $explanations[$key] = (string) ($raw['explanation'] ?? 'No explanation returned.');
        }

        $evaluation = $this->evaluator->evaluate($scores);

        return new PostEvaluationData(
            scores: $scores,
            explanations: $explanations,
            eeatAnalysis: (array) ($response['eeat_analysis'] ?? [
                'experience_signals' => [],
                'expertise_signals' => [],
                'authoritativeness_signals' => [],
                'trustworthiness_signals' => [],
            ]),
            aiDetectionRisk: (int) ($response['ai_detection_risk'] ?? 100),
            optimizationSuggestions: array_map('strval', (array) ($response['optimization_suggestions'] ?? [])),
            allScoresPass: $evaluation->allPass,
            overallAverage: $evaluation->overallAverage,
            evaluatorProvider: $provider,
        );
    }

    private function buildEvaluationPrompt(PostContentDraftData $draft, GeneratePostContentData $data): CacheablePrompt
    {
        $brief = implode("\n\n", array_filter([
            'BRIEF',
            "Topic: {$data->topic}",
            $data->angle !== null ? "Angle: {$data->angle}" : null,
            $data->keyTrend !== null ? "Key trend the draft was asked to verify: {$data->keyTrend}" : null,
        ]));

        return new CacheablePrompt(
            layers: [PromptLayer::short($brief)],
            tail: implode("\n\n", [
                'DRAFT TO SCORE',
                $draft->toScorableText(),
                'Score only evidence present in the draft. Fabricated first-hand experience or citations must fail.',
            ]),
            cacheKey: 'post-judge:'.md5($brief),
        );
    }

    private function scoringProgress(int $iteration): int
    {
        return (int) round((($iteration - 1) / PostContentQualityEvaluator::MAX_ITERATIONS) * 80) + 12;
    }
}
