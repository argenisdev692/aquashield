/**
 * What differs between the three template resources, in one place. It mirrors
 * `Modules\DocumentTemplates\Enums\TemplateKind` (slug, label, owner field); the
 * server stays authoritative for every rule, permission and route.
 */
type Option = Shared.Application.DTOs.SelectOptionData;

export type TemplateKind = Modules.DocumentTemplates.Enums.TemplateKind;
export type Template = Modules.DocumentTemplates.Data.DocumentTemplateData;

/** The request field that names a template's owner. */
export type TemplateOwnerField = 'alliance_company_uuid' | 'public_adjuster_uuid';

export interface TemplateOwner {
    /** The request and form field. A server 422 on it lands on the same control. */
    field: TemplateOwnerField;
    /** The list filter key the server reads. */
    filterKey: 'alliance_company' | 'public_adjuster';
    label: string;
    of: (template: Template) => Option | null;
}

export interface TemplateDefinition {
    kind: TemplateKind;
    /** URL prefix, the same as `TemplateKind::slug()`. */
    resource: string;
    title: string;
    /** Lower case, for sentences: "Delete the document template?". */
    singular: string;
    description: string;
    /** `null` for the company agreement: it has no owner to choose. */
    owner: TemplateOwner | null;
}

export const DOCUMENT_TEMPLATES: TemplateDefinition = {
    kind: 'general',
    resource: 'document-templates',
    title: 'Document templates',
    singular: 'document template',
    description: 'The company agreement and the files every claim is started from.',
    owner: null,
};

export const DOCUMENT_TEMPLATE_ALLIANCES: TemplateDefinition = {
    kind: 'alliance',
    resource: 'document-template-alliances',
    title: 'Alliance document templates',
    singular: 'alliance document template',
    description: 'One agreement per alliance company.',
    owner: {
        field: 'alliance_company_uuid',
        filterKey: 'alliance_company',
        label: 'Alliance company',
        of: (template) => template.alliance_company,
    },
};

export const DOCUMENT_TEMPLATE_ADJUSTERS: TemplateDefinition = {
    kind: 'adjuster',
    resource: 'document-template-adjusters',
    title: 'Adjuster document templates',
    singular: 'adjuster document template',
    description: 'One document per public adjuster.',
    owner: {
        field: 'public_adjuster_uuid',
        filterKey: 'public_adjuster',
        label: 'Public adjuster',
        of: (template) => template.public_adjuster,
    },
};

export const TEMPLATE_EXPORT_FORMATS = ['csv', 'xlsx', 'pdf'] as const;

export const templateUrl = (definition: TemplateDefinition, uuid?: string, tail = ''): string =>
    `/${definition.resource}${uuid === undefined ? '' : `/${uuid}`}${tail}`;

export const isHtmlTemplate = (template: Template): boolean => template.file_extension === 'html';

/** A redirect to a 15-minute signed link: open it as a navigation, never as an Inertia visit. */
export const templateDownloadUrl = (definition: TemplateDefinition, template: Template): string =>
    templateUrl(definition, template.uuid, '/download');

export const templatePdfUrl = (definition: TemplateDefinition, template: Template): string =>
    templateUrl(definition, template.uuid, '/pdf');
