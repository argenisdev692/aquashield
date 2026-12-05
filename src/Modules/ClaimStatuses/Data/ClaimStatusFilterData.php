<?php

declare(strict_types=1);

namespace Modules\ClaimStatuses\Data;

use Shared\Application\DTOs\CatalogFilterData;

final class ClaimStatusFilterData extends CatalogFilterData
{
    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['claim_status_name', 'created_at', 'updated_at'];
    }
}
