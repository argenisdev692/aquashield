<?php

declare(strict_types=1);

namespace Modules\EmailData\Data;

use Shared\Application\DTOs\CatalogFilterData;

final class EmailDataFilterData extends CatalogFilterData
{
    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['email', 'type', 'created_at', 'updated_at'];
    }
}
