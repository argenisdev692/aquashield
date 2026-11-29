<?php

declare(strict_types=1);

namespace Modules\Post\Application\Ports;

use Modules\Post\Application\DTOs\GeneratePostContentData;

interface PostGenerationDispatcherPort
{
    public function dispatch(string $generationUuid, GeneratePostContentData $data, int $causerId): void;
}
