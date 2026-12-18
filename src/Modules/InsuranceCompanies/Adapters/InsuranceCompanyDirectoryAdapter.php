<?php

declare(strict_types=1);

namespace Modules\InsuranceCompanies\Adapters;

use Modules\InsuranceCompanies\Models\InsuranceCompany;
use Modules\InsuranceCompanies\Support\InsuranceCompanyValidation;
use Shared\Domain\Ports\InsuranceCompanyDirectory;
use Shared\Infrastructure\Persistence\Catalog\CatalogCompanyDirectory;

/** This catalogue as other modules see it; bound in `SharedServiceProvider`. */
final class InsuranceCompanyDirectoryAdapter extends CatalogCompanyDirectory implements InsuranceCompanyDirectory
{
    public function normalizeInput(array $input): array
    {
        return InsuranceCompanyValidation::normalize($input);
    }

    protected function model(): string
    {
        return InsuranceCompany::class;
    }

    protected function writeRules(): array
    {
        return InsuranceCompanyValidation::rules();
    }
}
