<?php

declare(strict_types=1);

namespace Modules\Post\Application\Commands;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Str;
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
use Modules\Post\Domain\Ports\PostHtmlSanitizerPort;
use Modules\Post\Domain\Ports\PostPublicFeedCachePort;
use Modules\Post\Domain\Services\PostPublicationRules;
use SplFileInfo;
use Throwable;

final readonly class CreatePostHandler
{
    public function __construct(
        private PostRepositoryPort $posts,
        private PostAiGenerationRepositoryPort $generations,
        private PostCoverImageManagerPort $covers,
        private PostHtmlSanitizerPort $sanitizer,
        private PostPublicFeedCachePort $cache,
        private PostPublicationRules $publicationRules,
    ) {}

    public function handle(PostInputData $data, int $userId, ?SplFileInfo $coverImage = null): PostData
    {
        $this->publicationRules->assertValid($data->status, $data->scheduledAt);
        $content = $this->sanitizer->sanitize($data->content);

        if ($content === '') {
            throw InvalidPostStateException::contentEmpty();
        }

        $generation = $this->resolveGeneration($data->generationUuid, $userId);
        $generated = $generation?->result;
        $coverPath = $this->resolveGeneratedCover($data, $generated);

        $postUuid = null;
        $uploadedPath = null;

        if ($coverImage !== null) {
            $postUuid = (string) Str::uuid7();
            $uploadedPath = $this->covers->storeUpload($postUuid, $coverImage);
            $coverPath = $uploadedPath;
        }

        try {
            $post = $this->posts->create(new PostWriteData(
                title: $data->title,
                content: $content,
                categoryUuid: $data->categoryUuid,
                userId: $userId,
                status: $data->status,
                excerpt: $data->excerpt,
                coverImagePath: $coverPath,
                coverChanged: $coverPath !== null,
                metaTitle: $data->metaTitle,
                metaDescription: $data->metaDescription,
                metaKeywords: $data->metaKeywords,
                scheduledAt: $data->status === 'scheduled' ? $data->scheduledAt : null,
                publishedAt: $data->status === 'published' ? $this->now() : null,
                isAiGenerated: $generated !== null,
                aiProvider: $generated?->provider,
                aiGeneratedAt: $generated === null ? null : $this->now(),
                seoScore: $generated?->seoScore,
                eeatScore: $generated?->eeatScore,
                humanWritingIndex: $generated?->humanWritingIndex,
                aiDetectionRisk: $generated?->aiDetectionRisk,
                aiScores: $generated?->scores,
                uuid: $postUuid,
            ));
        } catch (Throwable $exception) {
            if ($uploadedPath !== null) {
                $this->covers->delete($uploadedPath);
            }

            throw $exception;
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
        /*
         * `remove_cover` wins over the generation's managed cover while the
         * generation still supplies the AI metadata. Without this, a user who
         * removed the cover in the review form would silently get it back.
         */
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
