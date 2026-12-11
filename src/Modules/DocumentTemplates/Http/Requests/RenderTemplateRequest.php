<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\DocumentTemplates\Enums\TemplateAbility;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Support\TemplateVariableValues;

/**
 * The values to fill a template with. Only the `POST` route reads them, from the
 * body, so client data never ends up in a URL or an access log.
 */
final class RenderTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = TemplateKind::ofRequest($this)->permission(TemplateAbility::View);

        return $this->user()?->can($permission->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        // The docblock on a rule is public API documentation, and fixes its type there.
        return [
            /**
             * Up to 100 values by `${name}`: text up to 2,000 characters, or a `data:image/png|jpeg;base64,` picture
             * such as a signature, at most 4 megapixels together.
             *
             * @var array<string, string|null>
             */
            'variables' => ['bail', 'sometimes', 'array', 'max:100', new TemplateVariableValues],
            'variables.*' => ['nullable', 'string', 'max:300000'],
        ];
    }

    /** @return array<string, string> */
    public function variables(): array
    {
        $variables = [];

        foreach ((array) $this->validated('variables', []) as $name => $value) {
            $variables[(string) $name] = is_string($value) ? $value : '';
        }

        return $variables;
    }
}
