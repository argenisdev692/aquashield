import { z } from 'zod';
import type { EsxFile } from '../definitions';

/**
 * Mirrors `Modules\EsxFiles\Http\Requests\EsxFileRequest` and `EsxFileName`. The
 * server opens the zip and looks for the estimate entry; this only catches the
 * obvious mistakes before an upload of up to 100 MB.
 */
export const ESX_MAX_FILE_MB = 100;
export const ESX_FILE_NAME_MAX = 200;
export const ESX_ACCEPT = '.esx';

const FILE_TYPE_MESSAGE = 'Choose an .esx file exported from Xactimate';

const hasEsxExtension = (file: File): boolean => file.name.toLowerCase().endsWith('.esx');

/** Path separators and control characters: what `EsxFileName::FORBIDDEN` refuses. */
const hasForbiddenCharacter = (name: string): boolean =>
    Array.from(name).some((character) => {
        const code = character.codePointAt(0) ?? 0;

        return character === '/' || character === '\\' || code <= 0x1f || code === 0x7f;
    });

const esxFile = z
    .instanceof(File, { error: FILE_TYPE_MESSAGE })
    .refine(hasEsxExtension, { error: FILE_TYPE_MESSAGE })
    .refine((file) => file.size <= ESX_MAX_FILE_MB * 1024 * 1024, {
        error: `The file must be ${ESX_MAX_FILE_MB} MB or smaller`,
    });

/**
 * A blank name is allowed: a new upload is named after its file and an edit
 * keeps the current name.
 */
export function esxFileSchema(creating: boolean) {
    return z.object({
        file_name: z
            .string()
            .trim()
            .max(ESX_FILE_NAME_MAX, `${ESX_FILE_NAME_MAX} characters maximum`)
            .refine((name) => !hasForbiddenCharacter(name), {
                error: 'The name cannot contain slashes or control characters',
            }),
        file: z
            .nullable(esxFile)
            .refine((file) => !creating || file !== null, { error: 'Choose a file to upload' }),
    });
}

export type EsxFileFormValues = z.infer<ReturnType<typeof esxFileSchema>>;

/** Form values for a new file, or for the one being edited. */
export function esxFileForm(file?: EsxFile): EsxFileFormValues {
    return { file_name: file?.file_name ?? '', file: null };
}
