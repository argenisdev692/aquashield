<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Support;

use Illuminate\Support\Str;
use Modules\DocumentTemplates\Enums\TemplateKind;

/** The single write contract of every template kind, web and API. */
final class TemplateValidation
{
    public const int MAX_FILE_KILOBYTES = 10_240;

    /**
     * On update every field is optional, but a field that is sent must be valid.
     * Whether the alliance company or the adjuster is available is decided by the
     * save action, under a lock.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(TemplateKind $kind, bool $creating): array
    {
        $required = $creating ? ['required'] : ['sometimes', 'required'];

        $rules = [
            'template_name' => [...$required, 'string', 'max:255'],
            'template_description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'template_type' => [...$required, 'string', 'max:100'],
            'file' => [
                ...($creating ? ['required'] : ['sometimes']),
                'file',
                'extensions:pdf,docx,html',
                'max:'.self::MAX_FILE_KILOBYTES,
                new TemplateDocumentFile,
            ],
        ];

        if ($kind === TemplateKind::Alliance) {
            $rules['alliance_company_uuid'] = [...$required, 'uuid'];
        }

        if ($kind === TemplateKind::Adjuster) {
            $rules['public_adjuster_uuid'] = [...$required, 'uuid'];
        }

        return $rules;
    }

    /**
     * Collapses stray whitespace, so equal types filter as one value.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        return array_map(static fn (mixed $value): mixed => is_string($value) ? Str::squish($value) : $value, $input);
    }
}
