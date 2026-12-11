<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Modules\TaxDocuments\Enums\TaxClassification;
use Modules\TaxDocuments\Enums\TinType;
use Modules\TaxDocuments\Models\W9Form;
use RuntimeException;
use Shared\Domain\Ports\HtmlPdfPort;
use Shared\Domain\Ports\PrivateStoragePort;

/**
 * The official Form W-9 (Rev. March 2024) as a page with variables, and the one
 * place a record's values are put into them. The result holds the full number.
 *
 * The form is read from the private bucket and carries legally required wording,
 * so a copy that is not the one reviewed with the code is never printed.
 */
final readonly class W9Template
{
    /** Rows of dashes long enough to cross out certification item 2. */
    private const int STRIKE_LENGTH = 59;

    private const int STRIKE_END_LENGTH = 20;

    /** Where the app reads the form from, in the private bucket. */
    public const string STORAGE_KEY = 'tax-documents/w9-2024-03.html';

    /**
     * SHA-256 of the reviewed form, line endings normalised. Changing the form or
     * its wording means changing this in the same reviewed commit.
     */
    public const string APPROVED_SHA256 = '2fbeaffd74299702986e5e0343f19a138926fae0b79428ca7b423cda4ab3522a';

    public function __construct(private HtmlPdfPort $pdf, private PrivateStoragePort $storage) {}

    /** @return string the PDF bytes */
    public function render(W9Form $form, ?string $signatureImage = null, ?CarbonImmutable $signedOn = null): string
    {
        return $this->pdf->render($this->html(), [
            ...$this->variables($form),
            'signature_image' => $signatureImage ?? '',
            'signature_date' => $signedOn?->format('m/d/Y') ?? '',
        ]);
    }

    /**
     * The form that is printed: the copy in the private bucket, and only while it
     * is the approved one.
     *
     * @throws RuntimeException when it is missing or is not the approved one
     */
    public function html(): string
    {
        $form = $this->stored()
            ?? throw new RuntimeException('The W-9 form is not in the private bucket: '.self::STORAGE_KEY.'.');

        return $this->approved($form, 'in the private bucket');
    }

    /** Whether the bucket already holds the approved form. */
    public function holdsApprovedForm(): bool
    {
        $form = $this->stored();

        return $form !== null && $this->matches($form);
    }

    /**
     * The reviewed form in the repository: what the bucket must hold, and what
     * W9TemplateSeeder puts there.
     *
     * @throws RuntimeException when the file is not the approved one
     */
    public function bundled(): string
    {
        return $this->approved(File::get(__DIR__.'/../Templates/w9-2024-03.html'), 'in the repository');
    }

    /**
     * Every field of the record, blank when it has no value.
     *
     * @return array<string, string>
     */
    public function variables(W9Form $form): array
    {
        $variables = [
            'name' => (string) $form->name,
            'business_name' => (string) $form->business_name,
            'llc_classification' => (string) $form->llc_classification,
            'other_classification' => (string) $form->other_classification,
            'check_foreign_partners' => $form->has_foreign_partners ? 'X' : '',
            'exempt_payee_code' => (string) $form->exempt_payee_code,
            'fatca_code' => (string) $form->fatca_code,
            'address' => (string) $form->address,
            'address_2' => (string) $form->address_2,
            'city' => (string) $form->city,
            'state' => (string) $form->state,
            'zip_code' => (string) $form->zip_code,
            'requester_name_address' => (string) $form->requester_name_address,
            'account_numbers' => (string) $form->account_numbers,
            'strike_item_2' => $form->backup_withholding ? str_repeat('—', self::STRIKE_LENGTH) : '',
            'strike_item_2_end' => $form->backup_withholding ? str_repeat('—', self::STRIKE_END_LENGTH) : '',
        ];

        foreach (TaxClassification::cases() as $classification) {
            $variables['check_'.$classification->value] = $form->tax_classification === $classification ? 'X' : '';
        }

        // One variable for each digit box; the boxes of the other number stay empty.
        foreach (TinType::cases() as $type) {
            $digits = $form->tin_type === $type ? (string) $form->tin : '';

            for ($box = 0; $box < 9; $box++) {
                $variables[$type->value.'_'.($box + 1)] = $digits[$box] ?? '';
            }
        }

        return $variables;
    }

    private function stored(): ?string
    {
        if (! $this->storage->exists(self::STORAGE_KEY)) {
            return null;
        }

        $copy = (string) tempnam(sys_get_temp_dir(), 'w9t');

        try {
            $this->storage->copyToLocal(self::STORAGE_KEY, $copy);

            return (string) file_get_contents($copy);
        } finally {
            @unlink($copy);
        }
    }

    /** Line endings differ between checkouts and uploads, and are not a different form. */
    private function matches(string $form): bool
    {
        return hash_equals(self::APPROVED_SHA256, hash('sha256', str_replace("\r\n", "\n", $form)));
    }

    private function approved(string $form, string $where): string
    {
        if (! $this->matches($form)) {
            throw new RuntimeException("The W-9 form {$where} is not the approved one.");
        }

        return str_replace("\r\n", "\n", $form);
    }
}
