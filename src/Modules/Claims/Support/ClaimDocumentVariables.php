<?php

declare(strict_types=1);

namespace Modules\Claims\Support;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Modules\CauseOfLosses\Models\CauseOfLoss;
use Modules\Claims\Models\Claim;
use Modules\Customers\Models\Customer;
use Shared\Domain\Ports\CompanyBrandingPort;
use Shared\Domain\Ports\PrivateStoragePort;
use Shared\Support\PhoneFormatter;

/**
 * The `${name}` values of a claim document.
 *
 * Only facts on record are filled. What a person signs or initials, and terms
 * the claim does not hold (price, cancellation, affected areas, actions taken,
 * work description), have no entry here and print blank.
 *
 * `${claim_number}` is the office's own number (`AQ-000123`), not the insurer's.
 */
final readonly class ClaimDocumentVariables
{
    private const string DATE = 'm/d/Y';

    public function __construct(
        private CompanyBrandingPort $company,
        private Container $container,
    ) {}

    /** @return array<string, string> */
    public function for(Claim $claim): array
    {
        $contacts = $claim->contacts();
        $primary = $contacts->first();
        $second = $contacts->get(1);
        $property = $claim->property;
        $company = $this->company->data();
        $today = CarbonImmutable::now((string) config('claims.timezone'));

        return [
            'client_names' => $contacts->map(fn (Customer $customer): string => $this->name($customer))->implode(' & '),
            'primary_client_name' => $primary === null ? '' : $this->name($primary),
            'second_client_name' => $second === null ? '' : $this->name($second),
            'primary_client_email' => (string) $primary?->email,
            'primary_client_phone' => $this->phone($primary?->home_phone),
            'primary_client_cell' => $this->phone($primary?->cell_phone),
            'address' => $property->address,
            'address_2' => (string) $property->address_2,
            'city' => (string) $property->city,
            'state' => (string) $property->state,
            'postal_code' => (string) $property->zip_code,
            'insurance_company' => (string) $claim->insuranceCompany?->insurance_company_name,
            'policy_number' => $claim->policy_number,
            'claim_number' => $claim->claim_internal_id,
            'date_of_loss' => (string) $claim->date_of_loss?->format(self::DATE),
            'type_damage' => (string) $claim->typeDamage->type_damage_name,
            'cause_of_loss' => $claim->causesOfLoss
                ->map(static fn (CauseOfLoss $cause): string => (string) $cause->cause_loss_name)
                ->implode(', '),
            'description_of_loss' => (string) $claim->description_of_loss,
            'declaration_of_damage' => (string) $claim->damage_description,
            'scope_of_work' => (string) $claim->scope_of_work,
            'date' => $today->format(self::DATE),
            'day' => $today->format('j'),
            'month' => $today->format('F'),
            'year' => $today->format('Y'),
            'time' => $today->format('g:i A'),
            'company_name' => (string) ($company['name'] ?? ''),
            'company_address' => implode(', ', array_filter([
                $company['address'] ?? null,
                $company['address_2'] ?? null,
                $company['city'] ?? null,
                trim(($company['state'] ?? '').' '.($company['zip_code'] ?? '')),
            ])),
            'company_email' => (string) ($company['support_email'] ?? ''),
            'signature_name' => (string) $claim->companyData?->name,
            'signature_image' => $this->companySignature($claim),
        ];
    }

    private function name(Customer $customer): string
    {
        return trim($customer->first_name.' '.$customer->last_name);
    }

    private function phone(?string $number): string
    {
        return $number === null || $number === '' ? '' : PhoneFormatter::national($number);
    }

    /**
     * The signature snapshot of the claim. Replacing the company signature
     * deletes the old file, so the current one stands in for a missing snapshot.
     */
    private function companySignature(Claim $claim): string
    {
        foreach ([$claim->signature_path, $claim->companyData?->signature_path] as $path) {
            if ($path === null || $path === '') {
                continue;
            }

            // Resolved only when there is a signature to read.
            $storage = $this->container->make(PrivateStoragePort::class);

            if (! $storage->exists($path)) {
                continue;
            }

            $copy = (string) tempnam(sys_get_temp_dir(), 'sig');

            try {
                $storage->copyToLocal($path, $copy);

                // Signatures are stored re-encoded as PNG.
                return 'data:image/png;base64,'.base64_encode((string) file_get_contents($copy));
            } finally {
                @unlink($copy);
            }
        }

        return '';
    }
}
