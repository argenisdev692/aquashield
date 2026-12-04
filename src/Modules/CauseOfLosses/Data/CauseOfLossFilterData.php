<?php

declare(strict_types=1);

namespace Modules\CauseOfLosses\Data;

use Shared\Application\DTOs\CatalogFilterData;

final class CauseOfLossFilterData extends CatalogFilterData
{
    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['cause_loss_name', 'severity', 'created_at', 'updated_at'];
    }
}
