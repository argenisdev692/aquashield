<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Data;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Modules\TaxDocuments\Models\W9Form;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * What the signed-in user may do with one version of a W-9. The policy decides;
 * the screen only shows or hides the control. The server asks again on every write.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class W9FormAbilitiesData extends Data
{
    public function __construct(
        public string $uuid,
        public bool $edit,
        public bool $delete,
        public bool $sign,
        public bool $fileSignedCopy,
        public bool $download,
    ) {}

    /** Needs `payee` loaded: the policy reads the kind. */
    public static function forForm(User $actor, W9Form $form): self
    {
        $gate = Gate::forUser($actor);

        return new self(
            uuid: $form->uuid,
            edit: $gate->allows('update', $form),
            delete: $gate->allows('delete', $form),
            sign: $gate->allows('signOnScreen', $form),
            fileSignedCopy: $gate->allows('fileSignedCopy', $form),
            download: $gate->allows('download', $form),
        );
    }
}
