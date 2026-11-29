<?php

declare(strict_types=1);

namespace Modules\Post\Application\Commands;

use Modules\Post\Application\DTOs\GeneratedPostContentData;
use Modules\Post\Application\DTOs\GeneratePostContentData;
use Modules\Post\Application\DTOs\PostContentDraftData;
use Modules\Post\Application\DTOs\PostEvaluationData;
use Modules\Post\Application\Ports\PostContentEvaluatorPort;
use Modules\Post\Application\Ports\PostContentGeneratorPort;
use Modules\Post\Application\Ports\PostCoverImageRendererPort;
use Modules\Post\Domain\Enums\PostAiGenerationStatus;
use Modules\Post\Domain\Exceptions\PostGenerationUnavailableException;
use Modules\Post\Domain\Ports\PostAiFailureLoggerPort;
use Modules\Post\Domain\Ports\PostGenerationProgressPort;
use Modules\Post\Domain\Services\PostContentQualityEvaluator;
use RuntimeException;
use Shared\Domain\Ports\AuditPort;
use Throwable;

final readonly class GeneratePostContentHandler
{
    public function __construct(
        private PostContentGeneratorPort $writer,
        private PostContentEvaluatorPort $judge,
        private PostCoverImageRendererPort $renderer,
        private PostContentQualityEvaluator $evaluator,
        private PostGenerationProgressPort $progress,
        private PostAiFailureLoggerPort $failures,
        private AuditPort $audit,
    ) {}

    public function handle(?string $generationUuid, GeneratePostContentData $data): GeneratedPostContentData
    {
        [$best, $bestEvaluation, $iterationsRan, $unavailable] = $this->runQualityLoop($generationUuid, $data);

        if ($best === null || $bestEvaluation === null) {
            throw $unavailable ?? new RuntimeException('Post content generation failed on every iteration.');
        }

        $cover = $this->renderer->render($generationUuid, $best, $data);
        $qualityWarning = ! $bestEvaluation->allScoresPass;

        $this->progress->report(
            $generationUuid,
            PostAiGenerationStatus::Completed,
            $qualityWarning ? 'Best attempt ready for review.' : 'Draft ready — all scores passed.',
            100,
            $iterationsRan,
        );

        $draft = new GeneratedPostContentData(
            title: $best->title,
            content: $best->content,
            excerpt: $best->excerpt,
            metaTitle: $best->metaTitle,
            metaDescription: $best->metaDescription,
            metaKeywords: $best->metaKeywords,
            imageMode: $data->imageMode,
            coverImagePath: $cover->path,
            coverImageUrl: $cover->url,
            imagePrompts: $cover->prompts,
            provider: $data->provider,
            seoScore: $bestEvaluation->scores['seo_score'],
            eeatScore: $bestEvaluation->scores['eeat_score'],
            viralityScore: $bestEvaluation->scores['virality_score'],
            roiScore: $bestEvaluation->scores['roi_score'],
            humanWritingIndex: $bestEvaluation->scores['human_writing_index'],
            aiDetectionRisk: $bestEvaluation->aiDetectionRisk,
            allScoresPass: $bestEvaluation->allScoresPass,
            iterationsRequired: $iterationsRan,
            qualityWarning: $qualityWarning,
            qualityWarningMessage: match (true) {
                ! $qualityWarning => null,
                $unavailable !== null => 'The AI provider became unavailable mid-run — showing the best attempt made before it did.',
                default => 'Maximum iterations reached — showing the best attempt for manual review.',
            },
            overallScoreAvg: $bestEvaluation->overallAverage,
            scores: $bestEvaluation->scores,
            eeatAnalysis: $bestEvaluation->eeatAnalysis,
            optimizationSuggestions: $bestEvaluation->optimizationSuggestions,
            seoAnalysis: $best->seoAnalysis,
            evaluatorProvider: $bestEvaluation->evaluatorProvider,
            imageError: $cover->errorMessage,
        );

        $this->audit->log(
            event: 'post.ai.content_generated',
            properties: [
                'generation_uuid' => $generationUuid,
                'provider' => $data->provider,
                'model' => $data->model,
                'evaluator_provider' => $bestEvaluation->evaluatorProvider,
                'image_mode' => $data->imageMode->value,
                'cover_rendered' => $cover->path !== null,
                'all_scores_pass' => $draft->allScoresPass,
                'iterations_required' => $draft->iterationsRequired,
                'quality_warning' => $draft->qualityWarning,
            ],
            logName: 'post',
        );

        return $draft;
    }

    /**
     * @return array{0: ?PostContentDraftData, 1: ?PostEvaluationData, 2: int, 3: ?PostGenerationUnavailableException}
     */
    private function runQualityLoop(?string $generationUuid, GeneratePostContentData $data): array
    {
        $best = null;
        $bestEvaluation = null;
        $previousWeaknesses = [];
        $iterationsRan = 0;
        $unavailable = null;

        for ($iteration = 1; $iteration <= PostContentQualityEvaluator::MAX_ITERATIONS; $iteration++) {
            try {
                $draft = $this->writer->generate($generationUuid, $data, $iteration, $previousWeaknesses);
                $evaluation = $this->judge->evaluate($generationUuid, $draft, $data, $iteration);
            } catch (PostGenerationUnavailableException $exception) {
                $this->failures->log('post.ai.provider_unavailable', ['iteration' => $iteration]);
                $unavailable = $exception;

                break;
            } catch (Throwable $exception) {
                $iterationsRan = $iteration;
                $this->failures->log('post.ai.iteration_failed', [
                    'iteration' => $iteration,
                    'exception' => $exception::class,
                ]);

                continue;
            }

            $iterationsRan = $iteration;

            if ($bestEvaluation === null || $evaluation->overallAverage > $bestEvaluation->overallAverage) {
                $best = $draft;
                $bestEvaluation = $evaluation;
            }

            if ($evaluation->allScoresPass) {
                break;
            }

            $previousWeaknesses = $this->evaluator->identifyWeaknesses(
                $evaluation->scores,
                $evaluation->explanations,
            );
        }

        return [$best, $bestEvaluation, $iterationsRan, $unavailable];
    }
}
