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

/**
 * The official Form W-9 (Rev. March 2024) as a page with variables, and the one
 * place a record's values are put into them. The result holds the full number.
 *
 * The form carries legally required wording, so no stored or uploaded copy can
 * replace the one reviewed with the code.
 */
final readonly class W9Template
{
    /** Rows of dashes long enough to cross out certification item 2. */
    private const int STRIKE_LENGTH = 59;

    private const int STRIKE_END_LENGTH = 20;

    /**
     * SHA-256 of the reviewed form, line endings normalised. Changing the form or
     * its wording means changing this in the same reviewed commit.
     */
    public const string APPROVED_SHA256 = '2fbeaffd74299702986e5e0343f19a138926fae0b79428ca7b423cda4ab3522a';

    public function __construct(private HtmlPdfPort $pdf) {}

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
     * The one form that is ever printed: the reviewed file in the repository.
     *
     * @throws RuntimeException when the file on disk is not the approved one
     */
    public function html(): string
    {
        // Line endings differ between checkouts and are not a different form.
        $form = str_replace("\r\n", "\n", File::get(__DIR__.'/../Templates/w9-2024-03.html'));

        if (! hash_equals(self::APPROVED_SHA256, hash('sha256', $form))) {
            throw new RuntimeException('The W-9 form on disk is not the approved one.');
        }

        return $form;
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
}
