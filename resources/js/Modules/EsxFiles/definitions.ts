/**
 * The ESX files screens in one place: copy, export formats and URL helpers. The
 * server stays authoritative for every rule, permission and route; this only
 * names what the screens link to.
 */
type Option = Shared.Application.DTOs.SelectOptionData;

export type EsxFile = Modules.EsxFiles.Data.EsxFileData;

export const ESX_FILES = {
    title: 'ESX files',
    singular: 'ESX file',
    description: 'Xactimate estimates, kept private and shared with public adjusters.',
} as const;

export const ESX_EXPORT_FORMATS = ['csv', 'xlsx', 'pdf'] as const;

/** The server rejects more than this many adjusters in one share. */
export const ESX_MAX_ASSIGNEES = 50;

export const esxFileUrl = (uuid?: string, tail = ''): string =>
    `/esx-files${uuid === undefined ? '' : `/${uuid}`}${tail}`;

/**
 * A redirect to a signed link that stops working after five minutes: open it as
 * a navigation, never as an Inertia visit.
 */
export const esxFileDownloadUrl = (file: EsxFile): string => esxFileUrl(file.uuid, '/download');

export const isDeleted = (file: EsxFile): boolean => file.deleted_at !== null;

/**
 * `null` is not "nobody": the server hides who else has a file from somebody it
 * was only shared with, so the screens say that instead of "not shared".
 */
export const assigneeLabels = (file: EsxFile): string[] | null =>
    file.assignees === null ? null : file.assignees.map((assignee: Option) => assignee.label);
