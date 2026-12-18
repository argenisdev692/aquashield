<?php

declare(strict_types=1);

namespace Modules\Claims\Support;

use Shared\Domain\Ports\CompanyDirectory;
use Shared\Domain\Ports\InsuranceCompanyDirectory;
use Shared\Domain\Ports\MortgageCompanyDirectory;
use Shared\Domain\Ports\PublicCompanyDirectory;

/** The three companies a claim names, keyed by the request field that names each. */
final readonly class ClaimCompanies
{
    public function __construct(
        private InsuranceCompanyDirectory $insurance,
        private PublicCompanyDirectory $public,
        private MortgageCompanyDirectory $mortgage,
    ) {}

    /** @return array<string, CompanyDirectory> */
    public function all(): array
    {
        return [
            'insurance_company' => $this->insurance,
            'public_company' => $this->public,
            'mortgage_company' => $this->mortgage,
        ];
    }
}
