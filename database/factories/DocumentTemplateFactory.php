<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\DocumentTemplates\Models\DocumentTemplate;

/**
 * @extends Factory<DocumentTemplate>
 */
class DocumentTemplateFactory extends Factory
{
    /** @var class-string<DocumentTemplate> */
    protected $model = DocumentTemplate::class;

    /**
     * @return array{
     *     template_name: string,
     *     template_description: string,
     *     template_type: string,
     *     template_path: string,
     *     uploaded_by: null
     * }
     */
    public function definition(): array
    {
        return [
            'template_name' => fake()->words(3, true),
            'template_description' => fake()->sentence(),
            'template_type' => 'Agreement',
            'template_path' => 'document-templates/'.Str::uuid7().'/template.pdf',
            'uploaded_by' => null,
        ];
    }
}
