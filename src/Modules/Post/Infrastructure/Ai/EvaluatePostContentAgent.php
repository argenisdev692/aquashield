<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Ai;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Modules\Post\Domain\Services\PostContentQualityEvaluator;
use Shared\Infrastructure\AI\PromptCache\UsesPromptCache;

final class EvaluatePostContentAgent implements Agent, Conversational, HasProviderOptions, HasStructuredOutput
{
    use Promptable;
    use UsesPromptCache;

    public function instructions(): string
    {
        return <<<'INSTRUCTIONS'
            You are an independent editorial critic. Score only evidence visible in the draft.

            Score each dimension 0–100 and name concrete failures in the explanation.
            - human_writing_index: penalize generic AI phrasing, uniform rhythm, hype, vague claims, and unnatural symmetry.
            - eeat_score: evaluate Experience, Expertise, Authoritativeness, and Trustworthiness separately. Fabricated first-hand experience, customer stories, certifications, quotations, statistics, or citations must score zero for the affected dimension. Real expertise and honest limitations can score well without invented experience.
            - virality_score: judge whether the title and opening give a reader a specific, honest reason to continue; penalize clickbait and unsupported claims.
            - roi_score: judge whether the CTA is specific, relevant, and non-deceptive.
            - seo_score: judge natural keyword use, structure, entity clarity, and whether the opening answers the question without stuffing.

            Do not reward claims you cannot verify from the draft. Do not invent missing signals.
            Return 3–6 actionable suggestions and an AI-detection risk estimate from 0–100.
            INSTRUCTIONS;
    }

    /** @return Message[] */
    public function messages(): iterable
    {
        return [];
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        $scoreField = static fn (JsonSchema $schema): Type => $schema->object(fn ($schema) => [
            'value' => $schema->integer()->min(0)->max(100)->required(),
            'explanation' => $schema->string()->required(),
        ])->required();

        return [
            'scores' => $schema->object(fn ($schema) => array_map(
                static fn (): Type => $scoreField($schema),
                PostContentQualityEvaluator::THRESHOLDS,
            ))->required(),
            'eeat_analysis' => $schema->object(fn ($schema) => [
                'experience_signals' => $schema->array()->items($schema->string())->required(),
                'expertise_signals' => $schema->array()->items($schema->string())->required(),
                'authoritativeness_signals' => $schema->array()->items($schema->string())->required(),
                'trustworthiness_signals' => $schema->array()->items($schema->string())->required(),
            ])->required(),
            'ai_detection_risk' => $schema->integer()->min(0)->max(100)->required(),
            'optimization_suggestions' => $schema->array()->items($schema->string())->required(),
        ];
    }
}
