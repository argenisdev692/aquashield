import { router } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import {
    DateField,
    FormAlert,
    FormErrorSummary,
    PhoneField,
    SelectField,
    StickyFormBar,
    TextareaField,
    TextField,
} from '@/Components/Forms';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { todayLocalIso } from '@/lib/date';
import { useFocusOnRejection, useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import { cn } from '@/lib/utils';
import { type CatalogDefinition, type CatalogField, type CatalogRecord } from '../definitions';
import {
    useCatalogAvailability,
    type CatalogFieldAvailability,
} from '../hooks/useCatalogAvailability';
import { catalogForm, catalogSchema, isEmailAddress } from '../schemas/catalog';
import ColorField from './ColorField';

const AVAILABILITY_TONE: Record<CatalogFieldAvailability['state'], string> = {
    idle: '',
    checking: 'text-surface-600 dark:text-surface-300',
    available: 'text-aq-success-strong',
    taken: 'text-aq-danger-strong',
    warning: 'text-aq-warning-strong',
    error: 'text-surface-600 dark:text-surface-300',
};

/**
 * The field's own error ("already taken" from the server, or Zod) says the same
 * thing the live check does. Show one of them: the error wins, the live region
 * stays mounted and empty.
 */
const withoutRepeat = (
    value: CatalogFieldAvailability,
    error: string | undefined,
): CatalogFieldAvailability => (error === undefined ? value : { ...value, message: '' });

/** Always mounted, so the live region announces its first message too. */
function AvailabilityMessage({ id, value }: { id: string; value: CatalogFieldAvailability }) {
    return (
        <p
            id={id}
            aria-live="polite"
            className={cn('mt-1 text-xs empty:mt-0', AVAILABILITY_TONE[value.state])}
        >
            {value.message}
        </p>
    );
}

interface CatalogFormProps {
    catalog: CatalogDefinition;
    record?: CatalogRecord;
}

export default function CatalogForm({ catalog, record }: CatalogFormProps) {
    const editing = record !== undefined;
    const base = `/${catalog.resource}`;
    const { form, errors, submit, submitAttempts, touch, setField } = useZodForm({
        initial: catalogForm(catalog, record),
        schema: catalogSchema(catalog),
    });

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    const [submitError, setSubmitError] = useState<string | null>(null);
    const alertsRef = useRef<HTMLDivElement>(null);
    useFocusOnRejection(form.processing, alertsRef);

    const name = form.data[catalog.nameKey] ?? '';
    const phone = form.data.phone ?? '';
    const nameHintId = useId();
    const phoneHintId = useId();
    // An untouched value is the record's own: nothing to ask the server.
    const nameAvailability = useCatalogAvailability(
        catalog.resource,
        'name',
        name,
        record?.uuid ?? null,
        // Half an address would read as "available": ask once it is one.
        name !== (record?.[catalog.nameKey] ?? '') &&
            (catalog.nameKind !== 'email' || isEmailAddress(name.trim())),
    );
    const phoneAvailability = useCatalogAvailability(
        catalog.resource,
        'phone',
        phone,
        record?.uuid ?? null,
        phone !== (record?.phone ?? ''),
    );

    const onSubmit = (event: React.SubmitEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        setSubmitError(null);
        submit(() => {
            // A 422 fills the fields. Anything else keeps the draft and says why.
            const { onHttpException, onNetworkError } = writeFailureHandlers(
                setSubmitError,
                `The ${catalog.singular} could not be saved. Try again.`,
            );
            const options = {
                preserveScroll: true,
                preserveState: 'errors',
                onHttpException,
                onNetworkError,
            } as const;

            if (record === undefined) {
                form.post(base, options);

                return;
            }

            form.put(`${base}/${record.uuid}`, options);
        });
    };

    const renderField = (field: CatalogField): React.ReactNode => {
        const shared = {
            label: field.label,
            name: field.key,
            error: errors[field.key],
            hint: field.hint,
            disabled: form.processing,
            onBlur: () => touch(field.key),
        };
        const value = form.data[field.key] ?? '';
        const change = (next: string | null): void => setField(field.key, next ?? '');

        switch (field.kind) {
            case 'select':
                return (
                    <SelectField
                        {...shared}
                        value={value}
                        onChange={change}
                        options={[...(field.options ?? [])]}
                        required
                    />
                );
            case 'date':
                return (
                    <DateField
                        {...shared}
                        value={value === '' ? null : value}
                        onChange={change}
                        max={todayLocalIso()}
                    />
                );
            case 'phone':
                return (
                    <div>
                        <PhoneField
                            {...shared}
                            value={value}
                            onChange={change}
                            describedBy={phoneHintId}
                        />
                        <AvailabilityMessage
                            id={phoneHintId}
                            value={withoutRepeat(phoneAvailability, errors[field.key])}
                        />
                    </div>
                );
            case 'color':
                return (
                    <ColorField
                        {...shared}
                        value={value}
                        onChange={change}
                        presets={field.presets ?? []}
                        preview={name.trim() || catalog.singular}
                    />
                );
            case 'textarea':
                return (
                    <TextareaField
                        {...shared}
                        value={value}
                        onChange={change}
                        rows={4}
                        maxLength={field.maxLength}
                    />
                );
            default:
                return (
                    <TextField
                        {...shared}
                        type={field.kind === 'text' ? 'text' : field.kind}
                        value={value}
                        onChange={change}
                        maxLength={field.maxLength}
                    />
                );
        }
    };

    const labels = Object.fromEntries(
        [{ key: catalog.nameKey, label: catalog.nameLabel }, ...catalog.fields].map((field) => [
            field.key,
            field.label,
        ]),
    );

    return (
        <>
            <form
                onSubmit={onSubmit}
                className="flex w-full flex-col gap-6"
                noValidate
                inert={form.processing}
            >
                <div ref={alertsRef} className="flex flex-col gap-3 empty:hidden">
                    <FormAlert message={submitError} />
                    <FormErrorSummary
                        errors={errors}
                        labels={labels}
                        submitAttempts={submitAttempts}
                    />
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Details</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-5 lg:grid-cols-2">
                        <div>
                            <TextField
                                label={catalog.nameLabel}
                                name={catalog.nameKey}
                                type={catalog.nameKind ?? 'text'}
                                // The browser would offer the user's own address.
                                autocomplete="off"
                                autoCapitalize={catalog.nameKind === 'email' ? 'none' : undefined}
                                hint={catalog.nameHint}
                                value={name}
                                onChange={(value) => setField(catalog.nameKey, value)}
                                onBlur={() => touch(catalog.nameKey)}
                                error={errors[catalog.nameKey]}
                                describedBy={nameHintId}
                                required
                                maxLength={255}
                                autoFocus={!editing}
                                disabled={form.processing}
                            />
                            <AvailabilityMessage
                                id={nameHintId}
                                value={withoutRepeat(nameAvailability, errors[catalog.nameKey])}
                            />
                        </div>

                        {catalog.fields.map((field) => (
                            <div
                                key={field.key}
                                className={field.kind === 'textarea' ? 'lg:col-span-2' : undefined}
                            >
                                {renderField(field)}
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <StickyFormBar
                    summary={name || `New ${catalog.singular}`}
                    isDirty={form.isDirty}
                    processing={form.processing}
                    submitLabel={editing ? 'Save changes' : `Create ${catalog.singular}`}
                    cancelLabel="Cancel"
                    onCancel={() => router.visit(editing ? `${base}/${record.uuid}` : base)}
                    idleLabel={editing ? 'Record loaded' : 'New record'}
                    idleTone="neutral"
                    processingLabel={editing ? 'Saving…' : 'Creating…'}
                />
            </form>

            <CrudDialog
                open={navigationGuard.pendingUrl !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        navigationGuard.cancelLeave();
                    }
                }}
                title="Discard changes?"
                description={`This ${catalog.singular} has unsaved changes. Leaving now discards them.`}
                confirmLabel="Discard changes"
                cancelLabel="Keep editing"
                confirmVariant="destructive"
                onConfirm={navigationGuard.confirmLeave}
            >
                <p className="text-sm text-surface-700 dark:text-surface-200">
                    The unsaved details will be lost.
                </p>
            </CrudDialog>
        </>
    );
}
