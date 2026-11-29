<?php

declare(strict_types=1);

namespace Modules\Post\Application\Queries;

use Modules\Post\Application\DTOs\PostPublicData;
use Modules\Post\Application\Ports\PostRepositoryPort;
use Modules\Post\Domain\Ports\PostPublicFeedCachePort;

final readonly class GetPublicPostHandler
{
    public function __construct(
        private PostRepositoryPort $posts,
        private PostPublicFeedCachePort $cache,
    ) {}

    public function handle(string $slug): ?PostPublicData
    {
        /** @var array<string, mixed>|null $payload */
        $payload = $this->cache->remember(
            'posts.public.slug.'.hash('sha256', $slug),
            fn (): ?array => $this->posts->findPublicBySlug($slug)?->toArray(),
        );

        return $payload === null ? null : PostPublicData::from($payload);
    }
}
