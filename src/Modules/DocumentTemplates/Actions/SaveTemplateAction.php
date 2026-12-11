<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Actions;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Modules\DocumentTemplates\Enums\TemplateField;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Models\DocumentTemplateAdjuster;
use Modules\DocumentTemplates\Models\DocumentTemplateAlliance;
use Modules\DocumentTemplates\Models\TemplateModel;
use Modules\DocumentTemplates\Support\TemplateFileStorage;
use Shared\Domain\Enums\Role;
use Throwable;

/**
 * The only create and update path. The file is written before the transaction,
 * so no storage call holds a row lock; it is removed again if the write fails,
 * and a replaced file is removed only after the commit. The unique index decides
 * whether the owner is free to hold the document.
 */
final readonly class SaveTemplateAction
{
    public function __construct(private TemplateFileStorage $files) {}

    /**
     * @param array<string, mixed> $attributes validated input
     * @param UploadedFile|null $file required on create, replaces the file on update
     * @param int|null $actorId recorded as the uploader of a new file; null when seeding without users
     * @param string|null $uuid the template to update, null to create one
     * @param string|null $existingPath a file already in the store, recorded instead of an upload
     */
    public function execute(
        TemplateKind $kind,
        array $attributes,
        ?UploadedFile $file,
        ?int $actorId,
        ?string $uuid = null,
        ?string $existingPath = null,
    ): TemplateModel {
        $uploaded = $file === null ? null : $this->files->store($kind, $file);
        $path = $uploaded ?? $existingPath;

        try {
            // The model is built inside the closure: a deadlock retry must not
            // reuse one that already believes it was written.
            [$template, $replaced] = DB::transaction(
                function () use ($kind, $attributes, $path, $actorId, $uuid): array {
                    $template = $uuid === null
                        ? $kind->newModel()
                        : $kind->query()->where('uuid', $uuid)->lockForUpdate()->firstOrFail();
                    $replaced = null;

                    $template->fillFields($attributes);

                    if ($template instanceof DocumentTemplateAlliance) {
                        $this->assignCompany($template, $attributes);
                    }

                    if ($template instanceof DocumentTemplateAdjuster) {
                        $this->assignAdjuster($template, $attributes);
                    }

                    if ($path !== null) {
                        $replaced = $uuid === null ? null : $template->path();
                        $template->setAttribute($template::column(TemplateField::Path), $path);
                        // Server-owned: never mass assignable, never read from the payload.
                        $template->uploaded_by = $actorId;
                    }

                    $template->save();

                    return [$template, $replaced];
                },
                attempts: 3,
            );
        } catch (Throwable $exception) {
            // Only what this call wrote: an adopted object is left where it was.
            if ($uploaded !== null) {
                $this->files->forget($uploaded);
            }

            throw $exception instanceof UniqueConstraintViolationException
                ? ValidationException::withMessages($kind->duplicateMessages())
                : $exception;
        }

        if ($replaced !== null) {
            $this->files->forget($replaced);
        }

        return $template;
    }

    /**
     * A template is only moved to an active company, held until the commit.
     * Keeping the current one is allowed even if it was deleted since.
     *
     * @param array<string, mixed> $attributes
     */
    private function assignCompany(DocumentTemplateAlliance $template, array $attributes): void
    {
        if (! array_key_exists('alliance_company_uuid', $attributes)) {
            return;
        }

        $company = AllianceCompany::query()
            ->withTrashed()
            ->where('uuid', $attributes['alliance_company_uuid'])
            ->sharedLock()
            ->first(['id', 'deleted_at']);

        $unchanged = $company !== null && $template->exists && $company->id === $template->alliance_company_id;

        if ($company === null || ($company->deleted_at !== null && ! $unchanged)) {
            throw ValidationException::withMessages(['alliance_company_uuid' => 'This alliance company is not available.']);
        }

        $template->alliance_company_id = $company->id;
    }

    /**
     * A template is only given to an active public adjuster, held until the
     * commit. Keeping the current owner is allowed even if it was deactivated.
     *
     * @param array<string, mixed> $attributes
     */
    private function assignAdjuster(DocumentTemplateAdjuster $template, array $attributes): void
    {
        if (! array_key_exists('public_adjuster_uuid', $attributes)) {
            return;
        }

        $user = User::query()
            ->withTrashed()
            ->where('uuid', $attributes['public_adjuster_uuid'])
            ->sharedLock()
            ->first(['id', 'deleted_at']);

        $unchanged = $user !== null && $template->exists && $user->id === $template->public_adjuster_id;
        $available = $user !== null
            && $user->deleted_at === null
            && $user->whereKey($user->id)
                ->whereHas('roles', static fn (Builder $role): Builder => $role->where('name', Role::PublicAdjuster->value))
                ->exists();

        if ($user === null || (! $available && ! $unchanged)) {
            throw ValidationException::withMessages(['public_adjuster_uuid' => 'This public adjuster is not available.']);
        }

        $template->public_adjuster_id = $user->id;
    }
}
