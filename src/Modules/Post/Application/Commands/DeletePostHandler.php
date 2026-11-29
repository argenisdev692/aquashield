<?php

declare(strict_types=1);

namespace Modules\Post\Application\Commands;

use Modules\Post\Application\Ports\PostRepositoryPort;
use Modules\Post\Domain\Ports\PostPublicFeedCachePort;

final readonly class DeletePostHandler
{
    public function __construct(
        private PostRepositoryPort $posts,
        private PostPublicFeedCachePort $cache,
    ) {}

    public function handle(string $uuid): bool
    {
        $deleted = $this->posts->softDelete($uuid);
        $this->cache->flush();

        return $deleted;
    }
}
