<?php

declare(strict_types=1);

namespace Modules\InsuranceCompanies\Data;

use Shared\Application\DTOs\CatalogFilterData;

final class InsuranceCompanyFilterData extends CatalogFilterData
{
    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['insurance_company_name', 'email', 'created_at', 'updated_at'];
    }
}
