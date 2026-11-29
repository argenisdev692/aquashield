<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Queue;

use Modules\Post\Application\DTOs\GeneratePostContentData;
use Modules\Post\Application\Ports\PostGenerationDispatcherPort;

final readonly class QueuedPostGenerationDispatcher implements PostGenerationDispatcherPort
{
    public function dispatch(string $generationUuid, GeneratePostContentData $data, int $causerId): void
    {
        GeneratePostContentJob::dispatch($generationUuid, $data, $causerId);
    }
}
