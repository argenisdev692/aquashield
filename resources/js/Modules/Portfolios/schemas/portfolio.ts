import { z } from 'zod';

type PortfolioData = Modules.Portfolios.Data.PortfolioData;
type ProjectTypeOption = Shared.Application.DTOs.SelectOptionData;

/**
 * Mirrors `Modules\Portfolios\Support\PortfolioValidation`; the server stays
 * authoritative and re-encodes every upload.
 */
export const PORTFOLIO_MAX_IMAGES = 20;
export const PORTFOLIO_MAX_IMAGE_MB = 5;
export const PORTFOLIO_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'] as const;

/** The value of the "no project type" choice: a select cannot hold an empty string. */
export const NO_PROJECT_TYPE = 'none';

const IMAGE_TYPE_MESSAGE = 'Choose JPEG, PNG or WebP images';

const imageFile = z
    .instanceof(File, { error: IMAGE_TYPE_MESSAGE })
    .refine((file) => PORTFOLIO_IMAGE_TYPES.some((type) => type === file.type), {
        error: IMAGE_TYPE_MESSAGE,
    })
    .refine((file) => file.size <= PORTFOLIO_MAX_IMAGE_MB * 1024 * 1024, {
        error: `Each image must be ${PORTFOLIO_MAX_IMAGE_MB} MB or smaller`,
    });

export const imagesSchema = z
    .array(imageFile)
    .max(PORTFOLIO_MAX_IMAGES, `Add at most ${PORTFOLIO_MAX_IMAGES} images`);

export const portfolioSchema = z.object({
    title: z.string().trim().min(1, 'Enter the title').max(255, '255 characters maximum'),
    description: z.string().trim().max(5000, '5000 characters maximum'),
    status: z.enum(['active', 'inactive'], { error: 'Choose a status' }),
    project_type_uuid: z.string(),
    images: imagesSchema,
});

export type PortfolioFormValues = z.infer<typeof portfolioSchema>;

/**
 * Form values for a new portfolio, or for the one being edited. A project type
 * that is no longer offered (deleted) starts as "none": the server rejects it.
 */
export function portfolioForm(
    projectTypes: readonly ProjectTypeOption[],
    portfolio?: PortfolioData,
): PortfolioFormValues {
    const offered = projectTypes.some((type) => type.value === portfolio?.project_type_uuid);

    return {
        title: portfolio?.title ?? '',
        description: portfolio?.description ?? '',
        status: portfolio?.status === 'inactive' ? 'inactive' : 'active',
        project_type_uuid: offered
            ? (portfolio?.project_type_uuid ?? NO_PROJECT_TYPE)
            : NO_PROJECT_TYPE,
        images: [],
    };
}

/** The server takes `null` for "no project type" and rejects the sentinel. */
export const projectTypeValue = (value: string): string | null =>
    value === NO_PROJECT_TYPE ? null : value;
