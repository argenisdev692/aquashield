<?php

declare(strict_types=1);

namespace Modules\ServiceCategories\Data;

use Shared\Application\DTOs\CatalogFilterData;

final class ServiceCategoryFilterData extends CatalogFilterData
{
    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['category', 'type', 'created_at', 'updated_at'];
    }
}
