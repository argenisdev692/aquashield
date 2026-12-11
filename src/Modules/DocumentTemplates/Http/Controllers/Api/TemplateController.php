<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\DocumentTemplates\Actions\IssueTemplateDownloadAction;
use Modules\DocumentTemplates\Actions\RenderTemplatePdfAction;
use Modules\DocumentTemplates\Actions\RestoreTemplatesAction;
use Modules\DocumentTemplates\Actions\SaveTemplateAction;
use Modules\DocumentTemplates\Data\DocumentTemplateCollectionData;
use Modules\DocumentTemplates\Data\DocumentTemplateDetailData;
use Modules\DocumentTemplates\Data\DocumentTemplateFilterData;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Http\Requests\BulkDeleteTemplatesRequest;
use Modules\DocumentTemplates\Http\Requests\BulkRestoreTemplatesRequest;
use Modules\DocumentTemplates\Http\Requests\RenderTemplateRequest;
use Modules\DocumentTemplates\Http\Requests\TemplateRequest;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\CatalogBulkResultData;

/**
 * Sanctum JSON surface of every template kind. Same rules, data and permissions
 * as the web; `store` and `update` live in the subclasses.
 */
abstract readonly class TemplateController
{
    public function __construct(private SaveTemplateAction $save) {}

    abstract protected function kind(): TemplateKind;

    #[Parameter('query', 'search', type: 'string', description: 'Every word must match the name, description or type.')]
    #[Parameter('query', 'type', type: 'string', description: 'Exact template type.')]
    #[Parameter('query', 'uploaded_by', type: 'string', format: 'uuid', description: 'Uploader user UUID.')]
    #[Parameter('query', 'alliance_company', type: 'string', format: 'uuid', description: 'Alliance company UUID; alliance templates only.')]
    #[Parameter('query', 'public_adjuster', type: 'string', format: 'uuid', description: 'Public adjuster user UUID; adjuster templates only.')]
    #[Parameter('query', 'date_from', type: 'string', format: 'date', description: 'Created on or after this UTC day.')]
    #[Parameter('query', 'date_to', type: 'string', format: 'date', description: 'Created on or before this UTC day.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: '-created_at', description: 'One of: created_at, updated_at, template_name, template_type; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $filters = DocumentTemplateFilterData::forTableQuery($request->query());

        $page = $this->kind()->queryFor($this->actor($request))
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(DocumentTemplateCollectionData::fromPaginator($page));
    }

    #[PathParameter('uuid', description: 'Template UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(Request $request, string $uuid): JsonResponse
    {
        return response()->json(DocumentTemplateDetailData::fromModel(
            $this->kind()->findFor($this->actor($request), $uuid, withTrashed: true),
        ));
    }

    /** A signed link to the file, valid for 15 minutes. Opening it saves the file. */
    #[PathParameter('uuid', description: 'Template UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function download(Request $request, IssueTemplateDownloadAction $issue, string $uuid): JsonResponse
    {
        return response()->json($issue->execute($this->kind(), $uuid, $this->actor($request)));
    }

    /** An HTML template as a PDF, with every variable left blank. */
    #[PathParameter('uuid', description: 'Template UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(200, 'The PDF', mediaType: 'application/pdf', type: 'string', format: 'binary')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Not an HTML template', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function pdf(Request $request, RenderTemplatePdfAction $render, string $uuid): Response
    {
        return $this->inline($render->execute($this->kind(), $uuid, [], $this->actor($request)));
    }

    /** An HTML template filled with `variables`, as a PDF. */
    #[PathParameter('uuid', description: 'Template UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(200, 'The PDF', mediaType: 'application/pdf', type: 'string', format: 'binary')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Not an HTML template, or invalid variables', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function fillPdf(RenderTemplateRequest $request, RenderTemplatePdfAction $render, string $uuid): Response
    {
        return $this->inline($render->execute($this->kind(), $uuid, $request->variables(), $this->actor($request)));
    }

    #[PathParameter('uuid', description: 'Template UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function destroy(Request $request, string $uuid): Response
    {
        if ($this->kind()->queryFor($this->actor($request))->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Template UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'The owner already has a document', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function restore(Request $request, RestoreTemplatesAction $restore, string $uuid): JsonResponse
    {
        if ($restore->execute($this->kind(), $this->actor($request), [$uuid]) === 0) {
            abort(404);
        }

        return response()->json($this->detail($uuid));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeleteTemplatesRequest $request): JsonResponse
    {
        $affected = $this->kind()->queryFor($this->actor($request))->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestoreTemplatesRequest $request, RestoreTemplatesAction $restore): JsonResponse
    {
        $affected = $restore->execute($this->kind(), $this->actor($request), BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    protected function persist(TemplateRequest $request, ?string $uuid = null): DocumentTemplateDetailData
    {
        $template = $this->save->execute(
            $this->kind(),
            $request->validated(),
            $request->templateFile(),
            (int) $request->user()?->getAuthIdentifier(),
            $uuid,
        );

        return $this->detail($template->uuid);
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

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }

    /** The body of a write the caller was just authorised to make. */
    private function detail(string $uuid): DocumentTemplateDetailData
    {
        return DocumentTemplateDetailData::fromModel($this->kind()->query()->findByUuid($uuid, withTrashed: true));
    }
}
