<?php

declare(strict_types=1);

namespace Modules\Post\Application\Ports;

use Modules\Post\Application\DTOs\GeneratePostContentData;
use Modules\Post\Application\DTOs\PostContentDraftData;
use Modules\Post\Application\DTOs\PostEvaluationData;

interface PostContentEvaluatorPort
{
    public function evaluate(
        ?string $generationUuid,
        PostContentDraftData $draft,
        GeneratePostContentData $data,
        int $iteration = 1,
    ): PostEvaluationData;
}
