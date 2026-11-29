<?php

declare(strict_types=1);

namespace Modules\Post\Tests\Unit;

use Modules\Post\Application\Commands\GeneratePostContentHandler;
use Modules\Post\Application\DTOs\GeneratePostContentData;
use Modules\Post\Application\DTOs\PostContentDraftData;
use Modules\Post\Application\DTOs\PostEvaluationData;
use Modules\Post\Application\DTOs\RenderedCoverImageData;
use Modules\Post\Application\Ports\PostContentEvaluatorPort;
use Modules\Post\Application\Ports\PostContentGeneratorPort;
use Modules\Post\Application\Ports\PostCoverImageRendererPort;
use Modules\Post\Domain\Enums\PostImageMode;
use Modules\Post\Domain\Ports\PostAiFailureLoggerPort;
use Modules\Post\Domain\Ports\PostGenerationProgressPort;
use Modules\Post\Domain\Services\PostContentQualityEvaluator;
use PHPUnit\Framework\TestCase;
use Shared\Domain\Ports\AuditPort;

class GeneratePostContentHandlerTest extends TestCase
{
    public function test_returns_the_winning_draft_and_renders_one_cover_without_a_database(): void
    {
        $data = new GeneratePostContentData(
            topic: 'Water mitigation',
            provider: 'anthropic',
            model: 'claude-sonnet-5-5',
            imageMode: PostImageMode::Full,
        );
        $draft = new PostContentDraftData(
            title: 'Draft',
            content: '<p>Body</p>',
            excerpt: 'Excerpt',
            metaTitle: 'Meta',
            metaDescription: 'Description',
            metaKeywords: 'water',
            coverImageConcept: ['title' => 'Concept', 'visual' => 'dry room'],
            seoAnalysis: ['primary_keyword' => 'water', 'lsi_keywords' => ['mitigation']],
            provider: 'anthropic',
        );
        $evaluation = new PostEvaluationData(
            scores: ['human_writing_index' => 80, 'eeat_score' => 80, 'virality_score' => 80, 'roi_score' => 80, 'seo_score' => 80],
            explanations: [],
            eeatAnalysis: ['experience_signals' => [], 'expertise_signals' => [], 'authoritativeness_signals' => [], 'trustworthiness_signals' => []],
            aiDetectionRisk: 10,
            optimizationSuggestions: [],
            allScoresPass: true,
            overallAverage: 80,
            evaluatorProvider: 'openai',
        );

        $writer = $this->createMock(PostContentGeneratorPort::class);
        $writer->expects($this->once())->method('generate')->willReturn($draft);
        $judge = $this->createMock(PostContentEvaluatorPort::class);
        $judge->expects($this->once())->method('evaluate')->willReturn($evaluation);
        $renderer = $this->createMock(PostCoverImageRendererPort::class);
        $renderer->expects($this->once())->method('render')->willReturn(new RenderedCoverImageData(
            prompts: ['background' => 'background', 'content' => 'content'],
            path: 'posts/ai/generation/cover.webp',
            url: 'https://example.com/cover.webp',
        ));

        $handler = new GeneratePostContentHandler(
            $writer,
            $judge,
            $renderer,
            new PostContentQualityEvaluator,
            $this->createMock(PostGenerationProgressPort::class),
            $this->createMock(PostAiFailureLoggerPort::class),
            $this->createMock(AuditPort::class),
        );

        $result = $handler->handle('generation', $data);

        $this->assertSame('Draft', $result->title);
        $this->assertTrue($result->allScoresPass);
        $this->assertSame(1, $result->iterationsRequired);
        $this->assertSame('posts/ai/generation/cover.webp', $result->coverImagePath);
    }
}
