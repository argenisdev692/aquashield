<?php

declare(strict_types=1);

namespace Modules\MortgageCompanies\Adapters;

use Modules\MortgageCompanies\Models\MortgageCompany;
use Modules\MortgageCompanies\Support\MortgageCompanyValidation;
use Shared\Domain\Ports\MortgageCompanyDirectory;
use Shared\Infrastructure\Persistence\Catalog\CatalogCompanyDirectory;

/** This catalogue as other modules see it; bound in `SharedServiceProvider`. */
final class MortgageCompanyDirectoryAdapter extends CatalogCompanyDirectory implements MortgageCompanyDirectory
{
    public function normalizeInput(array $input): array
    {
        return MortgageCompanyValidation::normalize($input);
    }

    protected function model(): string
    {
        return MortgageCompany::class;
    }

    protected function writeRules(): array
    {
        // Provenance is a manager's check, never part of an inline registration.
        return array_diff_key(MortgageCompanyValidation::rules(), ['source_url' => true, 'verified_at' => true]);
    }
}
