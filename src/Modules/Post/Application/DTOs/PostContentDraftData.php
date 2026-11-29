<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class PostContentDraftData extends Data
{
    /**
     * @param array{title: string, visual: string} $coverImageConcept
     * @param array{primary_keyword: string, lsi_keywords: list<string>} $seoAnalysis
     */
    public function __construct(
        public string $title,
        public string $content,
        public string $excerpt,
        public string $metaTitle,
        public string $metaDescription,
        public string $metaKeywords,
        public array $coverImageConcept,
        public array $seoAnalysis,
        public string $provider,
    ) {}

    #[\NoDiscard]
    public function toScorableText(): string
    {
        return implode("\n\n", [
            "Title: {$this->title}",
            "Excerpt: {$this->excerpt}",
            "Body:\n{$this->content}",
            "Meta title: {$this->metaTitle}",
            "Meta description: {$this->metaDescription}",
            "Meta keywords: {$this->metaKeywords}",
            "Primary keyword: {$this->seoAnalysis['primary_keyword']}",
            'LSI keywords: '.implode(', ', $this->seoAnalysis['lsi_keywords']),
        ]);
    }
}
