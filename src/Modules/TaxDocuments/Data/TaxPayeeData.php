<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Data;

use Illuminate\Database\Eloquent\Collection;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Form;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class TaxPayeeData extends Data
{
    /** @param list<W9FormData> $forms newest first; empty on lists */
    public function __construct(
        public string $uuid,
        public PayeeKind $kind,
        public string $displayName,
        public ?W9FormData $currentForm,
        public array $forms,
    ) {}

    /**
     * Needs `currentForm` loaded. With history, a caller that already holds the
     * versions, newest first, sets them as the `forms` relation and they are
     * read from there; otherwise they are queried once here.
     */
    public static function fromModel(TaxPayee $payee, bool $withHistory = false): self
    {
        return new self(
            uuid: $payee->uuid,
            kind: $payee->kind,
            displayName: $payee->display_name,
            currentForm: $payee->currentForm === null ? null : W9FormData::fromModel($payee->currentForm),
            forms: $withHistory
                ? array_values(self::history($payee)
                    ->map(static fn (W9Form $form): W9FormData => W9FormData::fromModel($form))
                    ->all())
                : [],
        );
    }

    /** @return Collection<int, W9Form> */
    private static function history(TaxPayee $payee): Collection
    {
        return $payee->relationLoaded('forms')
            ? $payee->forms
            : $payee->forms()->orderByDesc('version')->get();
    }
}
