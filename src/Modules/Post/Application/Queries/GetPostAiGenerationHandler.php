<?php

declare(strict_types=1);

namespace Modules\Post\Application\Queries;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Post\Application\DTOs\PostAiGenerationData;
use Modules\Post\Application\Ports\PostAiGenerationRepositoryPort;

final readonly class GetPostAiGenerationHandler
{
    public function __construct(private PostAiGenerationRepositoryPort $generations) {}

    public function handle(string $uuid, Authenticatable $user): ?PostAiGenerationData
    {
        return $this->generations->findByUuidForUser($uuid, (int) $user->getAuthIdentifier());
    }
}
