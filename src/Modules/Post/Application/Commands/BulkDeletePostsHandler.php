<?php

declare(strict_types=1);

namespace Modules\Post\Application\Commands;

use Modules\Post\Application\Ports\PostRepositoryPort;
use Modules\Post\Domain\Ports\PostPublicFeedCachePort;
use Shared\Application\DTOs\BulkUuidsData;

final readonly class BulkDeletePostsHandler
{
    public function __construct(
        private PostRepositoryPort $posts,
        private PostPublicFeedCachePort $cache,
    ) {}

    public function handle(BulkUuidsData $data): int
    {
        $count = $this->posts->bulkSoftDelete($data->uuids);
        $this->cache->flush();

        return $count;
    }
}
