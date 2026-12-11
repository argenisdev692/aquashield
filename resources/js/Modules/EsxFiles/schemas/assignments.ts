import { z } from 'zod';
import { ESX_MAX_ASSIGNEES, type EsxFile } from '../definitions';

/**
 * Mirrors `SyncEsxFileAssignmentsRequest`: the full set of adjusters a file is
 * shared with. An empty list unshares it, so it is valid.
 */
export const assignmentsSchema = z.object({
    public_adjuster_uuids: z
        .array(z.uuid({ error: 'Choose an adjuster from the list' }))
        .max(ESX_MAX_ASSIGNEES, `Share with ${ESX_MAX_ASSIGNEES} adjusters at most`)
        .refine((uuids) => new Set(uuids).size === uuids.length, {
            error: 'An adjuster can only be chosen once',
        }),
});

export type AssignmentsFormValues = z.infer<typeof assignmentsSchema>;

export const assignmentsForm = (file: EsxFile): AssignmentsFormValues => ({
    public_adjuster_uuids: (file.assignees ?? []).map((assignee) => assignee.value),
});
