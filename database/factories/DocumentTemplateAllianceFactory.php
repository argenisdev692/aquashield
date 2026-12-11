<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Modules\DocumentTemplates\Models\DocumentTemplateAlliance;

/**
 * @extends Factory<DocumentTemplateAlliance>
 */
class DocumentTemplateAllianceFactory extends Factory
{
    /** @var class-string<DocumentTemplateAlliance> */
    protected $model = DocumentTemplateAlliance::class;

    /**
     * @return array{
     *     template_name_alliance: string,
     *     template_description_alliance: string,
     *     template_type_alliance: string,
     *     template_path_alliance: string,
     *     alliance_company_id: AllianceCompanyFactory,
     *     uploaded_by: null
     * }
     */
    public function definition(): array
    {
        return [
            'template_name_alliance' => fake()->words(3, true),
            'template_description_alliance' => fake()->sentence(),
            'template_type_alliance' => 'Agreement',
            'template_path_alliance' => 'document-template-alliances/'.Str::uuid7().'/template.pdf',
            'alliance_company_id' => AllianceCompany::factory(),
            'uploaded_by' => null,
        ];
    }
}
