<?php

declare(strict_types=1);

namespace Modules\PublicCompanies\Data;

use Shared\Application\DTOs\CatalogFilterData;

final class PublicCompanyFilterData extends CatalogFilterData
{
    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['public_company_name', 'email', 'created_at', 'updated_at'];
    }
}
