<?php

declare(strict_types=1);

namespace Modules\Post\Application\Ports;

use Modules\Post\Application\DTOs\GeneratePostContentData;
use Modules\Post\Application\DTOs\PostContentDraftData;

interface PostContentGeneratorPort
{
    /**
     * @param list<array{score: string, current: int, target: int, gap: int, explanation: string}> $previousWeaknesses
     */
    public function generate(
        ?string $generationUuid,
        GeneratePostContentData $data,
        int $iteration = 1,
        array $previousWeaknesses = [],
    ): PostContentDraftData;
}
