<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Http\Controllers\Api;

use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Http\Requests\StoreDocumentTemplateAllianceRequest;
use Modules\DocumentTemplates\Http\Requests\UpdateDocumentTemplateAllianceRequest;

final readonly class DocumentTemplateAllianceController extends TemplateController
{
    /** Send `multipart/form-data` with the document in `file` (PDF, DOCX or self-contained HTML, at most 10 MB). */
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StoreDocumentTemplateAllianceRequest $request): JsonResponse
    {
        return response()->json($this->persist($request), 201);
    }

    /** To replace the file, send `POST` with `_method=PUT` as `multipart/form-data`. */
    #[PathParameter('uuid', description: 'Template UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdateDocumentTemplateAllianceRequest $request, string $uuid): JsonResponse
    {
        return response()->json($this->persist($request, $uuid));
    }

    protected function kind(): TemplateKind
    {
        return TemplateKind::Alliance;
    }
}
