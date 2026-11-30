<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Commands;

use Modules\SocialMedia\Application\Ports\SocialMediaContentRepositoryPort;
use Shared\Application\DTOs\BulkUuidsData;

/**
 * Restores a set of suspended content packages by UUID. Authorization
 * (permission:BULK_RESTORE_SOCIAL_MEDIA) is enforced at the route.
 */
final readonly class BulkRestoreSocialMediaContentHandler
{
    public function __construct(private SocialMediaContentRepositoryPort $content) {}

    public function handle(BulkUuidsData $data): int
    {
        return $this->content->bulkRestoreByUuid($data->uuids);
    }
}
