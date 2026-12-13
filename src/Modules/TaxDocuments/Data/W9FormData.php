<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Data;

use Modules\TaxDocuments\Enums\LlcClassification;
use Modules\TaxDocuments\Enums\TaxClassification;
use Modules\TaxDocuments\Enums\TinType;
use Modules\TaxDocuments\Enums\W9Status;
use Modules\TaxDocuments\Models\W9Form;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One version of a W-9. The number only ever appears masked. */
#[MapOutputName(SnakeCaseMapper::class)]
final class W9FormData extends Data
{
    public function __construct(
        public string $uuid,
        public int $version,
        public W9Status $status,
        public string $formRevision,
        public ?string $name,
        public ?string $businessName,
        public ?TaxClassification $taxClassification,
        public ?LlcClassification $llcClassification,
        public ?string $otherClassification,
        public bool $hasForeignPartners,
        public ?string $exemptPayeeCode,
        public ?string $fatcaCode,
        public ?string $address,
        // The snake case mapper leaves a digit where it is; requests say `address_2`.
        #[MapOutputName('address_2')]
        public ?string $address2,
        public ?string $city,
        public ?string $state,
        public ?string $zipCode,
        public ?string $requesterNameAddress,
        public ?string $accountNumbers,
        public ?TinType $tinType,
        public ?string $maskedTin,
        public bool $backupWithholding,
        public ?string $signedByName,
        public ?string $signedAt,
        public ?string $signedOn,
        public bool $hasSignedCopy,
        public ?string $createdAt,
    ) {}

    public static function fromModel(W9Form $form): self
    {
        return new self(
            uuid: $form->uuid,
            version: $form->version,
            status: $form->status,
            formRevision: $form->form_revision,
            name: $form->name,
            businessName: $form->business_name,
            taxClassification: $form->tax_classification,
            llcClassification: $form->llc_classification === null ? null : LlcClassification::from($form->llc_classification),
            otherClassification: $form->other_classification,
            hasForeignPartners: (bool) $form->has_foreign_partners,
            exemptPayeeCode: $form->exempt_payee_code,
            fatcaCode: $form->fatca_code,
            address: $form->address,
            address2: $form->address_2,
            city: $form->city,
            state: $form->state,
            zipCode: $form->zip_code,
            requesterNameAddress: $form->requester_name_address,
            accountNumbers: $form->account_numbers,
            tinType: $form->tin_type,
            maskedTin: $form->maskedTin(),
            backupWithholding: (bool) $form->backup_withholding,
            signedByName: $form->signed_by_name,
            signedAt: $form->signed_at?->toIso8601String(),
            // The date printed on the form, for a client to show as it is.
            signedOn: $form->signed_at?->toImmutable()->setTimezone(W9Form::timezone())->toDateString(),
            hasSignedCopy: $form->signed_copy_path !== null,
            createdAt: $form->created_at?->toIso8601String(),
        );
    }
}
