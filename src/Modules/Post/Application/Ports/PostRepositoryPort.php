<?php

declare(strict_types=1);

namespace Modules\Post\Application\Ports;

use Modules\Post\Application\DTOs\PostCategoryData;
use Modules\Post\Application\DTOs\PostCollectionData;
use Modules\Post\Application\DTOs\PostData;
use Modules\Post\Application\DTOs\PostFilterData;
use Modules\Post\Application\DTOs\PostPublicCollectionData;
use Modules\Post\Application\DTOs\PostPublicData;
use Modules\Post\Application\DTOs\PostWriteData;

interface PostRepositoryPort
{
    public function paginate(PostFilterData $filters, int $perPage, int $page): PostCollectionData;

    public function findByUuid(string $uuid): ?PostData;

    public function findLiveByUuid(string $uuid): ?PostData;

    public function publicPage(
        ?string $categoryUuid,
        ?string $search,
        string $sort,
        int $perPage,
        int $page,
    ): PostPublicCollectionData;

    public function findPublicBySlug(string $slug): ?PostPublicData;

    public function categoryIsActive(string $uuid): bool;

    /** @return list<PostCategoryData> */
    public function activeCategories(): array;

    public function create(PostWriteData $data): PostData;

    public function update(string $uuid, PostWriteData $data): ?PostData;

    public function softDelete(string $uuid): bool;

    public function restore(string $uuid): bool;

    /** @param list<string> $uuids */
    public function bulkSoftDelete(array $uuids): int;

    /** @param list<string> $uuids */
    public function bulkRestore(array $uuids): int;

    public function publishDue(): int;
}
