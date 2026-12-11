<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\DocumentTemplates\Enums\TemplateAbility;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Shared\Application\DTOs\BulkUuidsData;

/** Shared by both template kinds; the route says which permission applies. */
final class BulkRestoreTemplatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = TemplateKind::ofRequest($this)->permission(TemplateAbility::BulkRestore);

        return $this->user()?->can($permission->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return BulkUuidsData::rules();
    }
}
