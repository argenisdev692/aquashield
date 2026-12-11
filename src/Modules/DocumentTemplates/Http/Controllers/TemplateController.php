<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Response as InertiaResponse;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Modules\DocumentTemplates\Actions\IssueTemplateDownloadAction;
use Modules\DocumentTemplates\Actions\RenderTemplatePdfAction;
use Modules\DocumentTemplates\Actions\RestoreTemplatesAction;
use Modules\DocumentTemplates\Actions\SaveTemplateAction;
use Modules\DocumentTemplates\Data\DocumentTemplateCollectionData;
use Modules\DocumentTemplates\Data\DocumentTemplateDetailData;
use Modules\DocumentTemplates\Data\DocumentTemplateFilterData;
use Modules\DocumentTemplates\Enums\TemplateAbility;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Http\Requests\BulkDeleteTemplatesRequest;
use Modules\DocumentTemplates\Http\Requests\BulkRestoreTemplatesRequest;
use Modules\DocumentTemplates\Http\Requests\RenderTemplateRequest;
use Modules\DocumentTemplates\Http\Requests\TemplateRequest;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\SelectOptionData;
use Shared\Domain\Enums\Role;

/**
 * Inertia transport of every template kind. `store` and `update` live in the
 * subclasses, where each one names its own request.
 */
abstract readonly class TemplateController
{
    public function __construct(private SaveTemplateAction $save) {}

    abstract protected function kind(): TemplateKind;

    public function index(Request $request): InertiaResponse
    {
        $kind = $this->kind();
        $actor = $this->actor($request);
        $filters = DocumentTemplateFilterData::forTableQuery($request->query());

        $page = $kind->queryFor($actor)
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia($kind->page().'/Index', [
            'templates' => DocumentTemplateCollectionData::fromPaginator($page),
            'filters' => $filters,
            'types' => $kind->queryFor($actor)->types(),
            ...$this->options($actor),
            'canCreate' => $this->allows($actor, TemplateAbility::Create),
            'canView' => $this->allows($actor, TemplateAbility::View),
            'canUpdate' => $this->allows($actor, TemplateAbility::Update),
            'canDelete' => $this->allows($actor, TemplateAbility::Delete),
            'canRestore' => $this->allows($actor, TemplateAbility::Restore),
            'canBulkDelete' => $this->allows($actor, TemplateAbility::BulkDelete),
            'canBulkRestore' => $this->allows($actor, TemplateAbility::BulkRestore),
            'canExport' => $this->allows($actor, TemplateAbility::Export),
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        return inertia($this->kind()->page().'/Create', $this->options($this->actor($request)));
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $actor = $this->actor($request);
        $template = $this->kind()->findFor($actor, $uuid, withTrashed: true);
        $deleted = $template->deleted_at !== null;

        return inertia($this->kind()->page().'/Show', [
            'template' => DocumentTemplateDetailData::fromModel($template),
            'canUpdate' => ! $deleted && $this->allows($actor, TemplateAbility::Update),
            'canDelete' => ! $deleted && $this->allows($actor, TemplateAbility::Delete),
            'canRestore' => $deleted && $this->allows($actor, TemplateAbility::Restore),
        ]);
    }

    public function edit(Request $request, string $uuid): InertiaResponse
    {
        $actor = $this->actor($request);

        return inertia($this->kind()->page().'/Edit', [
            'template' => DocumentTemplateDetailData::fromModel($this->kind()->findFor($actor, $uuid)),
            ...$this->options($actor),
        ]);
    }

    /** Sends the browser to a short-lived signed link. */
    public function download(Request $request, IssueTemplateDownloadAction $issue, string $uuid): RedirectResponse
    {
        return redirect()->away($issue->execute($this->kind(), $uuid, $this->actor($request))->url);
    }

    /** An HTML template as a PDF, with every variable left blank. */
    public function pdf(Request $request, RenderTemplatePdfAction $render, string $uuid): Response
    {
        return $this->inline($render->execute($this->kind(), $uuid, [], $this->actor($request)));
    }

    /** An HTML template filled with `variables`, as a PDF. */
    public function fillPdf(RenderTemplateRequest $request, RenderTemplatePdfAction $render, string $uuid): Response
    {
        return $this->inline($render->execute($this->kind(), $uuid, $request->variables(), $this->actor($request)));
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        if ($this->kind()->queryFor($this->actor($request))->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', ucfirst($this->kind()->label()).' deleted.');
    }

    public function restore(Request $request, RestoreTemplatesAction $restore, string $uuid): RedirectResponse
    {
        if ($restore->execute($this->kind(), $this->actor($request), [$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', ucfirst($this->kind()->label()).' restored.');
    }

    public function bulkDelete(BulkDeleteTemplatesRequest $request): RedirectResponse
    {
        $affected = $this->kind()->queryFor($this->actor($request))->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreTemplatesRequest $request, RestoreTemplatesAction $restore): RedirectResponse
    {
        $affected = $restore->execute($this->kind(), $this->actor($request), BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'restored'));
    }

    protected function persist(TemplateRequest $request, ?string $uuid = null): RedirectResponse
    {
        $template = $this->save->execute(
            $this->kind(),
            $request->validated(),
            $request->templateFile(),
            (int) $this->actor($request)->id,
            $uuid,
        );

        return to_route($this->kind()->slug().'.show', ['uuid' => $template->uuid])
            ->with('status', ucfirst($this->kind()->label()).($uuid === null ? ' created.' : ' updated.'));
    }

    /**
     * The form and filter options.
     *
     * @return array{allianceCompanies?: list<SelectOptionData>, publicAdjusters?: list<SelectOptionData>}
     */
    private function options(User $actor): array
    {
        return match ($this->kind()) {
            TemplateKind::General => [],
            TemplateKind::Alliance => ['allianceCompanies' => $this->allianceCompanies()],
            // Only for those who assign templates: an adjuster must not get the list of the others.
            TemplateKind::Adjuster => $this->allows($actor, TemplateAbility::Create) || $this->allows($actor, TemplateAbility::Update)
                ? ['publicAdjusters' => $this->publicAdjusters()]
                : [],
        };
    }

    /** @return list<SelectOptionData> */
    private function publicAdjusters(): array
    {
        return array_values(
            User::query()
                ->whereHas('roles', static fn (Builder $role): Builder => $role->where('name', Role::PublicAdjuster->value))
                ->orderBy('first_name')
                ->get(['id', 'uuid', 'first_name', 'last_name'])
                ->map(static fn (User $user): SelectOptionData => new SelectOptionData($user->uuid, $user->name))
                ->all(),
        );
    }

    /** @return list<SelectOptionData> */
    private function allianceCompanies(): array
    {
        return array_values(
            AllianceCompany::query()
                ->orderBy('alliance_company_name')
                ->get(['uuid', 'alliance_company_name'])
                ->map(static fn (AllianceCompany $company): SelectOptionData => new SelectOptionData(
                    $company->uuid,
                    $company->alliance_company_name,
                ))
                ->all(),
        );
    }

    /** @param array{filename: string, pdf: string} $document */
    private function inline(array $document): Response
    {
        return new Response($document['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$document['filename'].'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function allows(User $actor, TemplateAbility $ability): bool
    {
        return $actor->can($this->kind()->permission($ability)->value);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }

    private function summary(int $affected, string $verb): string
    {
        return $affected.' '.$this->kind()->label().($affected === 1 ? '' : 's').' '.$verb.'.';
    }
}
