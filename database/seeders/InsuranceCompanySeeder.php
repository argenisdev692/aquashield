<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsCatalogRows;
use Illuminate\Database\Seeder;
use Shared\Domain\Services\UsPhoneNormalizer;

/**
 * Carriers imported from the previous system. Placeholder phones, truncated
 * numbers and emails that did not belong to the carrier were dropped to null.
 */
class InsuranceCompanySeeder extends Seeder
{
    use SeedsCatalogRows;

    /** @var list<array{0: string, 1: ?string, 2: ?string, 3: ?string}> name, phone, email, website */
    private const array COMPANIES = [
        ['Clear Insurance', null, null, null],
        ['Pekin Insurance', '(888) 735-4611', 'claims@pekininsurance.com', null],
        ['Openly', '(888) 808-4842', 'claims@openly.com', null],
        ['Plymouth Rock Assurance', '(844) 242-3555', 'rockcare@plymouthrock.com', 'https://www.plymouthrock.com'],
        ['American Family Insurance', '(800) 692-6326', null, null],
        ['Kemper Insurance', '(800) 353-6737', 'mail.claims@kemper.com', null],
        ['Narragansett Bay Insurance Company', '(800) 343-3375', null, 'https://www.nbic.com'],
        ['State Farm Lloyds', '(800) 732-5246', null, null],
        ['State Farm Fire and Casualty Company', '(845) 226-5005', 'statefarmfireclaims@statefarm.com', null],
        ['First Community Insurance Company', '(866) 401-1106', null, null],
        ['New London County Mutual Insurance Company', '(800) 962-0800', null, null],
        ['Roadrunner Indemnity Company', '(866) 522-0361', null, null],
        ['AAA Texas', null, null, null],
        ['Mesa Underwriters Specialty Insurance Company', '(866) 547-0868', null, null],
        ['American Mobile Insurance Exchange', '(844) 631-7819', null, null],
        ['Utica National Insurance Group', '(800) 598-8422', null, null],
        ['Merrimack Mutual Fire Insurance Company', '(978) 475-3300', null, null],
        ['American Automobile Association', '(800) 222-4357', null, 'https://www.aaa.com'],
        ['American Commerce Insurance Company', '(877) 627-3731', null, null],
        ['National Summit Insurance Company', '(800) 749-6419', 'claims@natlloyds.com', 'https://www.nationallloydsinsurance.com'],
        ['Bunker Hill Insurance Company', '(888) 472-5246', null, 'https://bunkerhillins.com'],
        ['The Providence Mutual Fire Insurance Company', '(877) 763-1800', null, null],
        ['United States Liability Insurance Company', '(888) 523-5545', null, null],
        ['Rockford Mutual Insurance Company', '(800) 747-7642', 'claims@rockfordmutual.com', 'https://www.rockfordmutual.com'],
        ['Chase', '(877) 530-8951', null, null],
        ['Church Mutual Insurance Company', '(800) 554-2642', 'claims@churchmutual.com', 'https://www.churchmutual.com'],
        ['Conifer Insurance Company', '(877) 263-6468', 'claims@coniferinsurance.com', null],
        ['NatGen Premier', null, null, null],
        ["Underwriters at Lloyd's of London", null, null, null],
        ['Next', '(800) 252-3439', null, null],
        ['The Hanover Insurance Group', '(800) 628-0250', 'firstreport@hanover.com', null],
        ['USAA Casualty Insurance Company', '(210) 531-8722', null, 'https://www.usaa.com'],
        ['Kingstone Insurance', '(800) 364-7045', 'claimreports@kingstoneic.com', null],
        ['Texas Farm Bureau Insurance', '(800) 224-7936', null, null],
        ['American Mercury Lloyds Insurance', '(888) 637-2176', 'wrhome@mercuryinsurance.com', 'https://www.mercuryinsurance.com'],
        ['Standard Guaranty Insurance Company', '(800) 652-1262', null, null],
        ['Slide Insurance Company', '(800) 748-2030', null, null],
        ['Spinnaker Insurance Company', '(888) 221-7742', null, null],
        ['VYRD Insurance Company', '(844) 217-6993', null, null],
        ['Andover', '(203) 744-2800', null, null],
        ['Branch Insurance Exchange', '(833) 427-2624', null, 'https://www.ourbranch.com'],
        ['American Integrity', '(866) 968-8390', 'claimsmail@aiiflorida.com', null],
        ['TypTap Insurance Company', '(844) 289-7968', 'claims@typtap.com', null],
        ['Bass Underwriters', '(954) 316-3198', 'claims@bassuw.com', null],
        ['SageSure', '(888) 316-0540', 'claimshelp@sagesure.com', 'https://www.sagesure.com'],
        ['Weston Specialty Insurance', null, null, null],
        ['Homeowners of America Insurance Company', '(866) 407-9896', 'claims@hoaic.com', null],
        ['Foremost Lloyds of Texas', '(616) 942-3000', 'myclaim@foremost.com', null],
        ['Southern Vanguard Insurance Company', '(888) 432-9393', 'rhpclaims@rhpga.com', null],
        ['Allied Trust', '(844) 200-2842', 'alliedclaims@transcynd.com', null],
        ['Praetorian Insurance Company', '(866) 318-2016', 'claimmail@us.qbe.com', null],
        ['Zurich American Insurance Company', '(877) 777-6440', null, null],
        ['Colonial Lloyds', '(866) 522-0361', null, null],
        ['Progressive Homesite', '(800) 466-3748', 'claimdocuments@afics.com', null],
        ['Safeco Insurance', '(800) 332-3226', 'imaging@libertymutual.com', null],
        ['Wellington Insurance Group', '(800) 880-0474', 'claims@wellingtoninsgroup.com', 'http://www.wellingtoninsgroup.com'],
        ['Berkshire Hathaway Guard', '(800) 673-2465', 'claims@guard.com', null],
        ['Citizens', '(866) 411-2742', 'claims.communications@citizensfla.com', 'https://www.citizensfla.com'],
        ['Progressive Insurance', '(866) 407-4844', null, 'https://www.progressive.com'],
        ['Other Not Mentioned Force Placed Policies', null, null, null],
    ];

    private const string PROGRESSIVE_ADDRESS = '6300 Wilson Mills Road, Mayfield Village, OH';

    public function run(): void
    {
        $ownerId = $this->ownerId();
        $rows = [];

        foreach (self::COMPANIES as [$name, $phone, $email, $website]) {
            $rows[] = [
                'insurance_company_name' => $name,
                'address' => $name === 'Progressive Insurance' ? self::PROGRESSIVE_ADDRESS : null,
                'phone' => $phone === null ? null : UsPhoneNormalizer::normalize($phone),
                'email' => $email,
                'website' => $website,
                'user_id' => $ownerId,
            ];
        }

        $this->insertMissing('insurance_companies', ['insurance_company_name'], $rows);
    }
}
