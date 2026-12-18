<?php

declare(strict_types=1);

namespace Modules\PublicCompanies\Adapters;

use Modules\PublicCompanies\Models\PublicCompany;
use Modules\PublicCompanies\Support\PublicCompanyValidation;
use Shared\Domain\Ports\PublicCompanyDirectory;
use Shared\Infrastructure\Persistence\Catalog\CatalogCompanyDirectory;

/** This catalogue as other modules see it; bound in `SharedServiceProvider`. */
final class PublicCompanyDirectoryAdapter extends CatalogCompanyDirectory implements PublicCompanyDirectory
{
    public function normalizeInput(array $input): array
    {
        return PublicCompanyValidation::normalize($input);
    }

    protected function model(): string
    {
        return PublicCompany::class;
    }

    protected function writeRules(): array
    {
        return PublicCompanyValidation::rules();
    }
}
