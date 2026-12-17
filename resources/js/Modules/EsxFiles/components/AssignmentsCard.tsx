/**
 * Who a file is shared with. The server takes the full set (an empty list
 * unshares) and revalidates every adjuster, so this is a courtesy, not a gate.
 */
import { useId, useState } from 'react';
import { FormAlert, MultiSelectField } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { esxFileUrl, ESX_MAX_ASSIGNEES, type EsxFile } from '../definitions';
import { assignmentsForm, assignmentsSchema } from '../schemas/assignments';

type Option = Shared.Application.DTOs.SelectOptionData;

const FIELD = 'public_adjuster_uuids';

/** A server 422 can land on the list or on one entry of it (`public_adjuster_uuids.2`). */
const fieldErrorOf = (errors: Partial<Record<string, string>>): string | undefined =>
    errors[FIELD] ?? Object.entries(errors).find(([key]) => key.startsWith(`${FIELD}.`))?.[1];

interface AssignmentsCardProps {
    file: EsxFile;
    adjusters: readonly Option[];
}

export default function AssignmentsCard({ file, adjusters }: AssignmentsCardProps) {
    const { form, errors, submit, touch, setField } = useZodForm({
        initial: assignmentsForm(file),
        schema: assignmentsSchema,
    });
    const [submitError, setSubmitError] = useState<string | null>(null);
    const headingId = useId();

    // An adjuster kept on the file may have been deactivated since: still shown, so it can be removed.
    const options = [
        ...adjusters,
        ...(file.assignees ?? []).filter(
            (assignee) => !adjusters.some((option) => option.value === assignee.value),
        ),
    ];

    const onSubmit = (event: React.SubmitEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        setSubmitError(null);
        submit(() => {
            form.put(esxFileUrl(file.uuid, '/assignments'), {
                preserveScroll: true,
                ...writeFailureHandlers(
                    setSubmitError,
                    'The sharing could not be saved. Try again.',
                ),
                onSuccess: () => form.setDefaults(),
            });
        });
    };

    return (
        <section aria-labelledby={headingId}>
            <Card>
                <CardHeader>
                    <CardTitle id={headingId}>Share with public adjusters</CardTitle>
                    <CardDescription>
                        Adjusters you choose can open and download this file while it is active.
                        They cannot change it or see who else has it.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
                        <FormAlert message={submitError} />
                        <MultiSelectField
                            name={FIELD}
                            label="Public adjusters"
                            value={form.data.public_adjuster_uuids}
                            options={options}
                            error={fieldErrorOf(errors)}
                            disabled={form.processing}
                            onBlur={() => touch(FIELD)}
                            onChange={(value) => setField(FIELD, value)}
                            placeholder="Not shared"
                            searchPlaceholder="Search adjusters…"
                            emptyText="No adjuster found"
                            hint={`Up to ${ESX_MAX_ASSIGNEES} adjusters. Clear the list to stop sharing.`}
                        />
                        <div>
                            <Button
                                type="submit"
                                disabled={form.processing || !form.isDirty}
                                aria-busy={form.processing || undefined}
                            >
                                {form.processing ? 'Saving…' : 'Save sharing'}
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </section>
    );
}
