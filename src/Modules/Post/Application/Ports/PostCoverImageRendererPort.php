<?php

declare(strict_types=1);

namespace Modules\Post\Application\Ports;

use Modules\Post\Application\DTOs\GeneratePostContentData;
use Modules\Post\Application\DTOs\PostContentDraftData;
use Modules\Post\Application\DTOs\RenderedCoverImageData;

interface PostCoverImageRendererPort
{
    public function render(
        ?string $generationUuid,
        PostContentDraftData $draft,
        GeneratePostContentData $data,
    ): RenderedCoverImageData;
}
