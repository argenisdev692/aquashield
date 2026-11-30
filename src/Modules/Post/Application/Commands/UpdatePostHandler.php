<?php

declare(strict_types=1);

namespace Modules\Post\Application\Commands;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Modules\Post\Application\DTOs\GeneratedPostContentData;
use Modules\Post\Application\DTOs\PostAiGenerationData;
use Modules\Post\Application\DTOs\PostData;
use Modules\Post\Application\DTOs\PostInputData;
use Modules\Post\Application\DTOs\PostWriteData;
use Modules\Post\Application\Ports\PostAiGenerationRepositoryPort;
use Modules\Post\Application\Ports\PostCoverImageManagerPort;
use Modules\Post\Application\Ports\PostRepositoryPort;
use Modules\Post\Domain\Enums\PostAiGenerationStatus;
use Modules\Post\Domain\Exceptions\InvalidPostStateException;
use Modules\Post\Domain\Exceptions\PostNotFoundException;
use Modules\Post\Domain\Ports\PostHtmlSanitizerPort;
use Modules\Post\Domain\Ports\PostPublicFeedCachePort;
use Modules\Post\Domain\Services\PostPublicationRules;
use SplFileInfo;
use Throwable;

final readonly class UpdatePostHandler
{
    public function __construct(
        private PostRepositoryPort $posts,
        private PostAiGenerationRepositoryPort $generations,
        private PostCoverImageManagerPort $covers,
        private PostHtmlSanitizerPort $sanitizer,
        private PostPublicFeedCachePort $cache,
        private PostPublicationRules $publicationRules,
    ) {}

    public function handle(string $uuid, PostInputData $data, int $userId, ?SplFileInfo $coverImage = null): PostData
    {
        $existing = $this->posts->findLiveByUuid($uuid) ?? throw PostNotFoundException::forUuid($uuid);
        $this->publicationRules->assertValid($data->status, $data->scheduledAt);
        $content = $this->sanitizer->sanitize($data->content);

        if ($content === '') {
            throw InvalidPostStateException::contentEmpty();
        }

        $generation = $this->resolveGeneration($data->generationUuid, $userId);
        $generated = $generation?->result;
        $coverPath = null;
        $coverChanged = false;
        $uploadedPath = null;

        if ($data->removeCover && $coverImage !== null) {
            throw new InvalidArgumentException('A cover image cannot be removed and replaced in the same request.');
        }

        if ($coverImage !== null) {
            $uploadedPath = $this->covers->storeUpload($uuid, $coverImage);
            $coverPath = $uploadedPath;
            $coverChanged = true;
        } elseif ($data->removeCover) {
            $coverChanged = true;
        } else {
            $coverPath = $this->resolveGeneratedCover($data, $generated);
            $coverChanged = $coverPath !== null;
        }

        try {
            $post = $this->posts->update($uuid, new PostWriteData(
                title: $data->title,
                content: $content,
                categoryUuid: $data->categoryUuid,
                userId: null,
                status: $data->status,
                excerpt: $data->excerpt,
                coverImagePath: $coverPath,
                coverChanged: $coverChanged,
                metaTitle: $data->metaTitle,
                metaDescription: $data->metaDescription,
                metaKeywords: $data->metaKeywords,
                scheduledAt: $data->status === 'scheduled' ? $data->scheduledAt : null,
                publishedAt: $data->status === 'published'
                    ? ($existing->publishedAt ?? $this->now())
                    : null,
                isAiGenerated: $generated !== null || $existing->isAiGenerated,
                aiProvider: $generated !== null ? $generated->provider : $existing->aiProvider,
                aiGeneratedAt: $generated === null ? null : $this->now(),
                seoScore: $generated !== null ? $generated->seoScore : $existing->seoScore,
                eeatScore: $generated !== null ? $generated->eeatScore : $existing->eeatScore,
                humanWritingIndex: $generated !== null ? $generated->humanWritingIndex : $existing->humanWritingIndex,
                aiDetectionRisk: $generated !== null ? $generated->aiDetectionRisk : $existing->aiDetectionRisk,
                aiScores: $generated?->scores,
            ));
        } catch (Throwable $exception) {
            if ($uploadedPath !== null) {
                $this->covers->delete($uploadedPath);
            }

            throw $exception;
        }

        if ($post === null) {
            if ($uploadedPath !== null) {
                $this->covers->delete($uploadedPath);
            }

            throw PostNotFoundException::forUuid($uuid);
        }

        $this->cache->flush();

        return $post;
    }

    private function resolveGeneration(?string $uuid, int $userId): ?PostAiGenerationData
    {
        if ($uuid === null) {
            return null;
        }

        $generation = $this->generations->findByUuidForUser($uuid, $userId);

        if ($generation === null) {
            throw InvalidPostStateException::generationNotOwned();
        }

        if ($generation->status !== PostAiGenerationStatus::Completed->value || $generation->result === null) {
            throw InvalidPostStateException::generationNotCompleted();
        }

        return $generation;
    }

    private function resolveGeneratedCover(PostInputData $data, ?GeneratedPostContentData $generated): ?string
    {
        if ($data->removeCover) {
            return null;
        }

        if ($data->coverImagePath === null) {
            return $generated?->coverImagePath;
        }

        if ($generated === null || $data->coverImagePath !== $generated->coverImagePath) {
            throw new InvalidArgumentException('The cover image reference is not owned by this generation.');
        }

        $this->covers->assertManagedPath($data->coverImagePath);

        return $data->coverImagePath;
    }

    private function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }
}
