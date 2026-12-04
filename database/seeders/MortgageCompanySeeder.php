<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsCatalogRows;
use Illuminate\Database\Seeder;
use Shared\Domain\Services\UsPhoneNormalizer;

/**
 * Twenty US mortgage servicers and their insurance claim (loss draft) contacts.
 *
 * Contacts were read from each servicer's own site on 2026-12-04. Where that was
 * not possible the field stays null: a wrong number sends a claim check astray.
 * Former Mr. Cooper loans are now serviced under Rocket Mortgage.
 */
class MortgageCompanySeeder extends Seeder
{
    use SeedsCatalogRows;

    private const string VERIFIED_AT = '2026-12-04';

    private const string CLAIM_PORTAL = 'https://www.insuranceclaimcheck.com';

    public function run(): void
    {
        $ownerId = $this->ownerId();
        $rows = [];

        foreach ($this->servicers() as $servicer) {
            $phone = $servicer['phone'] ?? null;
            $sourceUrl = $servicer['source_url'] ?? null;

            $rows[] = [
                'mortgage_company_name' => $servicer['name'],
                'address' => $servicer['address'] ?? null,
                'phone' => $phone === null ? null : UsPhoneNormalizer::normalize($phone),
                'email' => $servicer['email'] ?? null,
                'website' => $servicer['website'],
                'source_url' => $sourceUrl,
                'verified_at' => $sourceUrl === null ? null : self::VERIFIED_AT,
                'user_id' => $ownerId,
            ];
        }

        $this->insertMissing('mortgage_companies', ['mortgage_company_name'], $rows);
    }

    /**
     * @return list<array{name: string, website: string, phone?: string, email?: string, address?: string, source_url?: string}>
     */
    private function servicers(): array
    {
        return [
            [
                'name' => 'Rocket Mortgage',
                'phone' => '(866) 825-9302',
                'website' => 'https://www.rocketmortgage.com',
                'source_url' => 'https://www.rocketmortgage.com/learn/filing-a-homeowners-insurance-claim-after-a-natural-disaster',
            ],
            [
                'name' => 'Chase Home Lending',
                'phone' => '(866) 742-1461',
                'address' => 'Chase, P.O. Box 6546, Springfield, OH 45501',
                'website' => self::CLAIM_PORTAL.'/chase',
                'source_url' => 'https://www.chase.com/personal/mortgage/insurance-claim',
            ],
            [
                'name' => 'Wells Fargo Home Mortgage',
                'phone' => '(866) 826-4902',
                'website' => 'https://www.wellsfargo.com/mortgage/manage-account/disaster-recovery/',
                'source_url' => 'https://www.wellsfargo.com/mortgage/manage-account/disaster-recovery/',
            ],
            [
                'name' => 'Pennymac Loan Services',
                'phone' => '(866) 314-0498',
                'website' => 'https://www.pennymac.com/property-damage-disaster-assistance',
                'source_url' => 'https://www.pennymac.com/property-damage-disaster-assistance',
            ],
            [
                'name' => 'Newrez / Shellpoint Mortgage Servicing',
                'phone' => '(877) 826-4433',
                'address' => 'Shellpoint Mortgage Servicing c/o PFIC, Attn: Loss Draft Department, PO Box 7087, Troy, MI 48007-7087',
                'website' => 'https://www.shellpointmtg.com',
                'source_url' => 'https://www.shellpointmtg.com/helpful-tips/mortgage-help/damaged-property-learn-about-the-insurance-loss-claim-process/',
            ],
            [
                'name' => 'Lakeview Loan Servicing',
                'phone' => '(800) 355-7145',
                'website' => self::CLAIM_PORTAL,
                'source_url' => 'https://www.mylakeviewloan.com/help-center/escrow/insurance-claim-check',
            ],
            [
                'name' => 'U.S. Bank Home Mortgage',
                'phone' => '(855) 205-6693',
                'website' => 'https://www.usbank.com/customer-service/knowledge-base/KB0069891.html',
                'source_url' => 'https://www.usbank.com/customer-service/knowledge-base/KB0069891.html',
            ],
            [
                'name' => 'Truist',
                'phone' => '(866) 528-1567',
                'website' => self::CLAIM_PORTAL,
                'source_url' => 'https://www.truist.com/mortgage/manage-your-mortgage/natural-disaster-assistance',
            ],
            [
                'name' => 'Flagstar',
                'phone' => '(800) 350-7067',
                'website' => self::CLAIM_PORTAL,
                'source_url' => 'https://www.myloansflagstar.com/help-center/escrow/insurance-claim-check',
            ],
            [
                'name' => 'Freedom Mortgage',
                'phone' => '(855) 690-5900',
                'address' => 'Freedom Mortgage, Attention: Loss Draft Department, P.O. Box 6501, Springfield, OH 45501-6501',
                'website' => self::CLAIM_PORTAL.'/FreedomMortgage',
                'source_url' => 'https://www.freedommortgage.com/customer-center/insurance-department',
            ],
            [
                'name' => 'loanDepot',
                'phone' => '(888) 884-5322',
                'address' => 'Attention: Loss Draft Department, PO Box 5099, Troy, MI 48007-5009',
                'website' => 'https://www.loandepot.com/about/loan-servicing',
                'source_url' => 'https://www.loandepot.com/about/loan-servicing',
            ],
            [
                'name' => 'Carrington Mortgage Services',
                'phone' => '(800) 561-4567',
                'website' => 'https://info.carringtonmortgage.com/information-center/what-is-loss-draft',
                'source_url' => 'https://info.carringtonmortgage.com/information-center/what-is-loss-draft',
            ],
            [
                'name' => 'Select Portfolio Servicing (SPS)',
                'phone' => '(800) 641-2754',
                'address' => 'Select Portfolio Servicing, Inc., P.O. Box 7277, Springfield, OH 45501-7277',
                'website' => 'https://www.spservicing.com',
                'source_url' => 'https://www.spservicing.com/StaticDetails/ContactUs',
            ],
            [
                'name' => 'USAA Mortgage',
                'phone' => '(855) 358-9208',
                'website' => self::CLAIM_PORTAL,
                'source_url' => 'https://homeusaa.com/help-center/escrow/insurance-claim-check',
            ],
            [
                'name' => 'Rushmore Servicing',
                'phone' => '(800) 303-2219',
                'website' => self::CLAIM_PORTAL,
                'source_url' => 'https://www.rushmoreservicing.com/help-center/escrow/insurance-claim-check',
            ],
            [
                'name' => 'Randolph-Brooks Federal Credit Union (RBFCU)',
                'email' => 'reservicing@rbfcu.org',
                'address' => 'RBFCU Mortgage Servicing Department, P.O. Box 2097, Universal City, TX 78148',
                'website' => 'https://www.rbfcu.org',
                'source_url' => 'https://www.rbfcu.org/learn/faqs/home-loans-realty-faqs/how-do-i-get-requested-insurance-documents-to-rbfcu',
            ],

            // Contact not confirmed on the servicer's site: complete before use.
            ['name' => 'PNC Mortgage', 'website' => self::CLAIM_PORTAL.'/433'],
            ['name' => 'Bank of America', 'website' => 'https://www.bankofamerica.com/customer-service/contact-us/mortgage-home-equity/'],
            ['name' => 'PHH / Onity Mortgage', 'website' => 'https://www.mortgagequestions.com'],
            ['name' => 'LoanCare', 'website' => 'https://myloancare.com'],
        ];
    }
}
