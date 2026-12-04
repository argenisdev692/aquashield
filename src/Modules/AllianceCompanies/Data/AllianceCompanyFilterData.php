<?php

declare(strict_types=1);

namespace Modules\AllianceCompanies\Data;

use Shared\Application\DTOs\CatalogFilterData;

final class AllianceCompanyFilterData extends CatalogFilterData
{
    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['alliance_company_name', 'email', 'created_at', 'updated_at'];
    }
}
