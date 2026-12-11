<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\DocumentTemplates\Models\DocumentTemplateAdjuster;

/**
 * @extends Factory<DocumentTemplateAdjuster>
 */
class DocumentTemplateAdjusterFactory extends Factory
{
    /** @var class-string<DocumentTemplateAdjuster> */
    protected $model = DocumentTemplateAdjuster::class;

    /**
     * @return array{
     *     template_name_adjuster: string,
     *     template_description_adjuster: string,
     *     template_type_adjuster: string,
     *     template_path_adjuster: string,
     *     public_adjuster_id: UserFactory,
     *     uploaded_by: null
     * }
     */
    public function definition(): array
    {
        return [
            'template_name_adjuster' => fake()->words(3, true),
            'template_description_adjuster' => fake()->sentence(),
            'template_type_adjuster' => 'Agreement',
            'template_path_adjuster' => 'document-template-adjusters/'.Str::uuid7().'/template.pdf',
            'public_adjuster_id' => User::factory(),
            'uploaded_by' => null,
        ];
    }
}
