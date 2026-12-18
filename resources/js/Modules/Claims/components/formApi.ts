/** What every block of the claim form reads and writes, on create and on edit. */
import type { ClaimFormValues } from '../schemas/claim';

export interface ClaimFormApi {
    data: ClaimFormValues;
    /** By the server's field path, for example `customer.email`. */
    errorFor: (field: string) => string | undefined;
    setField: <K extends keyof ClaimFormValues>(field: K, value: ClaimFormValues[K]) => void;
    /** For a value whose errors come back under other names. */
    clearErrors: (fields: readonly string[]) => void;
    disabled: boolean;
}

/** The first message about `key` or any field under it. */
export const firstErrorUnder = (
    errors: Partial<Record<string, string>>,
    key: string,
): string | undefined =>
    Object.entries(errors).find(([field]) => field === key || field.startsWith(`${key}.`))?.[1];
