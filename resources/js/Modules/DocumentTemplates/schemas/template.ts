import { z } from 'zod';
import type { Template, TemplateDefinition } from '../definitions';

/**
 * Mirrors `Modules\DocumentTemplates\Support\TemplateValidation`. The server
 * checks the real content (a PDF, a DOCX without macros, inert HTML), so this
 * only catches the obvious mistakes before an upload of up to 10 MB.
 */
export const TEMPLATE_MAX_FILE_MB = 10;
export const TEMPLATE_EXTENSIONS = ['pdf', 'docx', 'html'] as const;
export const TEMPLATE_ACCEPT = TEMPLATE_EXTENSIONS.map((extension) => `.${extension}`).join(',');

const FILE_TYPE_MESSAGE = 'Choose a PDF, DOCX or HTML file';

const hasAllowedExtension = (file: File): boolean => {
    const extension = file.name.split('.').pop()?.toLowerCase() ?? '';

    return TEMPLATE_EXTENSIONS.some((allowed) => allowed === extension);
};

const templateFile = z
    .instanceof(File, { error: FILE_TYPE_MESSAGE })
    .refine(hasAllowedExtension, { error: FILE_TYPE_MESSAGE })
    .refine((file) => file.size <= TEMPLATE_MAX_FILE_MB * 1024 * 1024, {
        error: `The file must be ${TEMPLATE_MAX_FILE_MB} MB or smaller`,
    });

/**
 * The form carries both owner fields so a server 422 on either one finds its
 * control; only the definition's own field is validated and sent.
 */
export function templateSchema(definition: TemplateDefinition, creating: boolean) {
    const owned = (field: 'alliance_company_uuid' | 'public_adjuster_uuid') =>
        definition.owner?.field === field
            ? z.string().min(1, `Choose the ${definition.owner.label.toLowerCase()}`)
            : z.string();

    return z.object({
        template_name: z
            .string()
            .trim()
            .min(1, 'Enter the name')
            .max(255, '255 characters maximum'),
        template_type: z
            .string()
            .trim()
            .min(1, 'Enter the type')
            .max(100, '100 characters maximum'),
        template_description: z.string().trim().max(255, '255 characters maximum'),
        alliance_company_uuid: owned('alliance_company_uuid'),
        public_adjuster_uuid: owned('public_adjuster_uuid'),
        file: z
            .nullable(templateFile)
            .refine((file) => !creating || file !== null, { error: 'Choose a file to upload' }),
    });
}

export type TemplateFormValues = z.infer<ReturnType<typeof templateSchema>>;

/** Form values for a new template, or for the one being edited. */
export function templateForm(
    definition: TemplateDefinition,
    template?: Template,
): TemplateFormValues {
    return {
        template_name: template?.template_name ?? '',
        template_type: template?.template_type ?? '',
        template_description: template?.template_description ?? '',
        alliance_company_uuid:
            definition.owner?.field === 'alliance_company_uuid'
                ? (template?.alliance_company?.value ?? '')
                : '',
        public_adjuster_uuid:
            definition.owner?.field === 'public_adjuster_uuid'
                ? (template?.public_adjuster?.value ?? '')
                : '',
        file: null,
    };
}
