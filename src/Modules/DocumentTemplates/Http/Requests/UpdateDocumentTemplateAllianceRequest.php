<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Http\Requests;

use Modules\DocumentTemplates\Enums\TemplateAbility;
use Modules\DocumentTemplates\Enums\TemplateKind;

final class UpdateDocumentTemplateAllianceRequest extends TemplateRequest
{
    public function kind(): TemplateKind
    {
        return TemplateKind::Alliance;
    }

    protected function ability(): TemplateAbility
    {
        return TemplateAbility::Update;
    }
}
