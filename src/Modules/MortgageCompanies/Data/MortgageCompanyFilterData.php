<?php

declare(strict_types=1);

namespace Modules\MortgageCompanies\Data;

use Shared\Application\DTOs\CatalogFilterData;

final class MortgageCompanyFilterData extends CatalogFilterData
{
    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['mortgage_company_name', 'email', 'verified_at', 'created_at', 'updated_at'];
    }
}
