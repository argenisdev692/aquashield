<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Actions;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Modules\DocumentTemplates\Enums\TemplateKind;

/**
 * Restores the templates the user may see. An owner holds one active document,
 * so a restore that would give it a second one is refused, all or nothing.
 */
final readonly class RestoreTemplatesAction
{
    /**
     * @param array<int, string> $uuids
     * @return int rows restored; unknown and active ids are skipped
     */
    public function execute(TemplateKind $kind, User $actor, array $uuids): int
    {
        try {
            return $kind->queryFor($actor)->restoreEach($uuids);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages($kind->duplicateMessages());
        }
    }
}
