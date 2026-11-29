<?php

declare(strict_types=1);

namespace Modules\Post\Application\Queries;

use Modules\Post\Application\DTOs\PostPublicCollectionData;
use Modules\Post\Application\DTOs\PublicPostFilterData;
use Modules\Post\Application\Ports\PostRepositoryPort;
use Modules\Post\Domain\Ports\PostPublicFeedCachePort;

final readonly class ListPublicPostsHandler
{
    public function __construct(
        private PostRepositoryPort $posts,
        private PostPublicFeedCachePort $cache,
    ) {}

    public function handle(PublicPostFilterData $filters, int $perPage, int $page): PostPublicCollectionData
    {
        $key = 'posts.public.'.hash('sha256', json_encode([
            'category' => $filters->categoryUuid,
            'search' => $filters->search,
            'sort' => $filters->sort,
            'page' => $page,
            'per_page' => $perPage,
        ], JSON_THROW_ON_ERROR));

        /** @var array<string, mixed> $payload */
        $payload = $this->cache->remember($key, fn (): array => $this->posts
            ->publicPage($filters->categoryUuid, $filters->search, $filters->sort, $perPage, $page)
            ->toArray());

        return PostPublicCollectionData::from($payload);
    }
}
