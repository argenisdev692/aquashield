<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Http\Requests\StoreDocumentTemplateAdjusterRequest;
use Modules\DocumentTemplates\Http\Requests\UpdateDocumentTemplateAdjusterRequest;

final readonly class DocumentTemplateAdjusterController extends TemplateController
{
    public function store(StoreDocumentTemplateAdjusterRequest $request): RedirectResponse
    {
        return $this->persist($request);
    }

    /** With a new file, send `POST` with `_method=PUT`: browsers only post multipart. */
    public function update(UpdateDocumentTemplateAdjusterRequest $request, string $uuid): RedirectResponse
    {
        return $this->persist($request, $uuid);
    }

    protected function kind(): TemplateKind
    {
        return TemplateKind::Adjuster;
    }
}
