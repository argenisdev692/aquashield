/**
 * The claim form's error summary, on create and on edit: a nested field is
 * named in words, and its link focuses the control that holds it.
 */
import { FormErrorSummary } from '@/Components/Forms';
import { focusFieldByName, type FormErrorMap } from '@/lib/forms';
import { errorTarget, SIGNER_ROLES } from '../definitions';
import { filledSigners, type ClaimFormValues } from '../schemas/claim';

const parentOf = (path: string): string => path.split('.')[0] ?? path;

export default function ClaimErrorSummary({
    errors,
    nested,
    values,
    submitAttempts,
}: {
    errors: FormErrorMap;
    /** The schema's issues by full path; `errors` only has their first part. */
    nested: FormErrorMap;
    values: ClaimFormValues;
    submitAttempts: number;
}) {
    // List the fields themselves, not the block they are filed under.
    const inner = Object.entries(nested).filter(([path]) => parentOf(path) in errors);
    const blocks = new Set(inner.map(([path]) => parentOf(path)));
    const listed = Object.fromEntries([
        ...Object.entries(errors).filter(([field]) => !blocks.has(field)),
        ...inner,
    ]);
    const signers = filledSigners(values).flatMap(({ role }) =>
        SIGNER_ROLES.filter((place) => place.value === role),
    );

    return (
        <FormErrorSummary
            errors={listed}
            labels={Object.fromEntries(
                Object.keys(listed).map((field) => [field, errorTarget(field, signers).label]),
            )}
            submitAttempts={submitAttempts}
            onFieldFocus={(field) => focusFieldByName(errorTarget(field, signers).control)}
        />
    );
}
