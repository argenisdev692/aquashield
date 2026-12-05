<?php

declare(strict_types=1);

namespace Modules\Products\Data;

use Shared\Application\DTOs\CatalogFilterData;

final class CategoryProductFilterData extends CatalogFilterData
{
    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['category_product_name', 'created_at', 'updated_at'];
    }
}
