<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Modules\DocumentTemplates\Enums\TemplateAbility;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Support\TemplateValidation;

/**
 * The create and update requests of both kinds. A subclass only says which one
 * it is, from the class itself: the OpenAPI generator reads the rules without a
 * route.
 */
abstract class TemplateRequest extends FormRequest
{
    abstract public function kind(): TemplateKind;

    abstract protected function ability(): TemplateAbility;

    public function authorize(): bool
    {
        return $this->user()?->can($this->kind()->permission($this->ability())->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return TemplateValidation::rules($this->kind(), $this->ability() === TemplateAbility::Create);
    }

    public function templateFile(): ?UploadedFile
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? $file : null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(TemplateValidation::normalize($this->only(['template_name', 'template_type'])));
    }
}
