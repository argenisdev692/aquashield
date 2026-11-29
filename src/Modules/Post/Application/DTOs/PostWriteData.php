<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

/**
 * Persistence-facing post write contract. It contains no HTTP or Eloquent types
 * and lets the repository map an explicit allowlist instead of accepting an
 * arbitrary attribute array.
 */
final readonly class PostWriteData
{
    /**
     * @param array<string, mixed>|null $aiScores
     */
    public function __construct(
        public string $title,
        public string $content,
        public string $categoryUuid,
        public ?int $userId,
        public string $status,
        public ?string $excerpt = null,
        public ?string $coverImagePath = null,
        public bool $coverChanged = false,
        public ?string $metaTitle = null,
        public ?string $metaDescription = null,
        public ?string $metaKeywords = null,
        public ?string $scheduledAt = null,
        public ?string $publishedAt = null,
        public bool $isAiGenerated = false,
        public ?string $aiProvider = null,
        public ?string $aiGeneratedAt = null,
        public ?int $seoScore = null,
        public ?int $eeatScore = null,
        public ?int $humanWritingIndex = null,
        public ?int $aiDetectionRisk = null,
        public ?array $aiScores = null,
        public ?string $uuid = null,
    ) {}
}
