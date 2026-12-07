import { z } from 'zod';

type ProjectTypeData = Modules.Portfolios.Data.ProjectTypeData;
type CategoryOption = Shared.Application.DTOs.SelectOptionData;

/**
 * Mirrors `Modules\Portfolios\Support\ProjectTypeValidation`; the server stays
 * authoritative (the title is unique within a service category, ignoring case).
 */
const bounded = (max: number) => z.string().trim().max(max, `${max} characters maximum`);

export const projectTypeSchema = z.object({
    service_category_uuid: z.string().min(1, 'Choose a service category'),
    title: bounded(255).min(1, 'Enter the title'),
    description: bounded(5000),
});

export type ProjectTypeFormValues = z.infer<typeof projectTypeSchema>;

/**
 * Form values for a new project type, or for the one being edited. A category
 * that is no longer offered starts empty, so the user has to pick a valid one.
 */
export function projectTypeForm(
    categories: readonly CategoryOption[],
    projectType?: ProjectTypeData,
): ProjectTypeFormValues {
    const offered = categories.some(
        (category) => category.value === projectType?.service_category_uuid,
    );

    return {
        service_category_uuid: offered ? (projectType?.service_category_uuid ?? '') : '',
        title: projectType?.title ?? '',
        description: projectType?.description ?? '',
    };
}
