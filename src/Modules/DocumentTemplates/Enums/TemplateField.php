<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Enums;

/**
 * The template columns both tables share, under their wire names. The alliance
 * table suffixes each one; `TemplateModel::column()` is the only translation.
 */
enum TemplateField: string
{
    case Name = 'template_name';
    case Description = 'template_description';
    case Type = 'template_type';
    case Path = 'template_path';
}
