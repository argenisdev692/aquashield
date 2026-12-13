<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Data;

use Modules\TaxDocuments\Models\W9Form;
use Modules\TaxDocuments\Support\W9CertificationWording;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * What a signer reads before accepting. Both hashes go back with the signature:
 * `sha256` for the wording and `draft_sha256` for the content of the draft.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class W9CertificationData extends Data
{
    public function __construct(
        public string $revision,
        public string $wording,
        public string $sha256,
        // Item 2 is crossed out on the form of a payee under backup withholding.
        public bool $item2Struck,
        public string $draftSha256,
    ) {}

    public static function forForm(W9Form $form): self
    {
        return new self(
            revision: W9CertificationWording::REVISION,
            wording: W9CertificationWording::text(),
            sha256: W9CertificationWording::sha256(),
            item2Struck: (bool) $form->backup_withholding,
            draftSha256: $form->contentSha256(),
        );
    }
}
