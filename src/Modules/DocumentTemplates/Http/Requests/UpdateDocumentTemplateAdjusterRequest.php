<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Http\Requests;

use Modules\DocumentTemplates\Enums\TemplateAbility;
use Modules\DocumentTemplates\Enums\TemplateKind;

final class UpdateDocumentTemplateAdjusterRequest extends TemplateRequest
{
    public function kind(): TemplateKind
    {
        return TemplateKind::Adjuster;
    }

    protected function ability(): TemplateAbility
    {
        return TemplateAbility::Update;
    }
}
