/** The draft form: a new estimate, a supplement, or an edit of a draft. */
import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    FilterSelectField,
    FormAlert,
    FormErrorSummary,
    SelectField,
    StickyFormBar,
    TextareaField,
    TextField,
    UnsavedChangesDialog,
} from '@/Components/Forms';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { useFocusOnRejection, useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import {
    estimateUrl,
    moneyFromCents,
    TYPE_OPTIONS,
    typeLabel,
    type EstimateDetail,
} from '../definitions';
import { searchEstimateClaims } from '../hooks/estimateRequests';
import {
    estimateForm,
    estimatePayload,
    estimateSchema,
    type EstimateFormData,
} from '../schemas/estimate';
import { previewTotals } from '../schemas/totals';
import EstimateLines from './EstimateLines';
import TotalsSummary from './TotalsSummary';

interface EstimateFormProps {
    /** The draft being edited. */
    estimate?: EstimateDetail;
    /** The approved estimate being supplemented. */
    parent?: EstimateDetail | null;
    /** A claim chosen before the form opened. */
    claim?: Shared.Application.DTOs.SelectOptionData | null;
}

const LABELS: Record<string, string> = {
    claim_uuid: 'Claim',
    type: 'Type',
    notes: 'Note to the customer',
    overhead_percent: 'Overhead',
    profit_percent: 'Profit',
    tax_percent: 'Tax',
    deductible: 'Deductible',
    items: 'Lines',
    parent_uuid: 'Original estimate',
    status: 'Status',
    updated_at: 'Estimate',
};

const LINE_LABELS: Record<string, string> = {
    section: 'section',
    name: 'item',
    description: 'description',
    unit: 'unit',
    quantity: 'quantity',
    unit_price: 'unit price',
    depreciation: 'depreciation',
    product_uuid: 'product',
};

/** "items.2.unit_price" reads as "Line 3 unit price". */
const lineLabels = (keys: readonly string[]): Record<string, string> =>
    Object.fromEntries(
        keys.flatMap((key) => {
            const [root, index, field] = key.split('.');

            return root === 'items' && field !== undefined
                ? [[key, `Line ${Number(index) + 1} ${LINE_LABELS[field] ?? field}`]]
                : [];
        }),
    );

export default function EstimateForm({ estimate, parent = null, claim = null }: EstimateFormProps) {
    const editing = estimate !== undefined;
    const supplement =
        parent !== null || (estimate !== undefined && estimate.summary.parent_uuid !== null);
    const [initial] = useState<EstimateFormData>(() =>
        estimateForm({ estimate, parent, claimUuid: claim?.value }),
    );
    const { form, errors, nestedErrors, fieldError, submit, submitAttempts, touch, setField } =
        useZodForm<EstimateFormData>({ initial, schema: estimateSchema });
    const [submitError, setSubmitError] = useState<string | null>(null);
    const alertsRef = useRef<HTMLDivElement>(null);

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    useFocusOnRejection(form.processing, alertsRef);

    // A line's own message replaces the general "Lines" one.
    const summaryErrors = { ...errors, ...nestedErrors };

    if (Object.keys(nestedErrors).length > 0) {
        delete summaryErrors.items;
    }

    const totals = previewTotals(form.data.items, form.data);
    // A draft of a claim that is shown, not picked.
    const fixed = estimate?.summary ?? parent?.summary;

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
                'The estimate could not be saved. Try again.',
            );
            const options = {
                preserveScroll: true,
                preserveState: 'errors',
                onHttpException,
                onNetworkError,
            } as const;

            form.transform((data) =>
                estimatePayload(data, { estimate, parentUuid: parent?.summary.uuid }),
            );

            if (estimate === undefined) {
                form.post(estimateUrl(), options);

                return;
            }

            form.put(estimateUrl(estimate.summary.uuid), options);
        });
    };

    const rate = (key: 'overhead_percent' | 'profit_percent' | 'tax_percent' | 'deductible') => ({
        name: key,
        value: form.data[key],
        error: errors[key],
        disabled: form.processing,
        onBlur: () => touch(key),
        onChange: (value: string) => setField(key, value),
        inputMode: 'decimal' as const,
    });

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
                        errors={summaryErrors}
                        labels={{ ...LABELS, ...lineLabels(Object.keys(summaryErrors)) }}
                        submitAttempts={submitAttempts}
                    />
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Estimate</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-5 lg:grid-cols-2">
                        {fixed === undefined ? (
                            <FilterSelectField
                                name="claim_uuid"
                                label="Claim"
                                value={form.data.claim_uuid || null}
                                onChange={(value) =>
                                    setField('claim_uuid', value === null ? '' : String(value))
                                }
                                options={claim === null ? [] : [claim]}
                                fetcher={searchEstimateClaims}
                                placeholder="Choose a claim"
                                emptyText="No claim with a registered scope sheet."
                                hint="Only claims whose scope sheet is registered are listed."
                                error={errors.claim_uuid}
                                disabled={form.processing}
                                required
                            />
                        ) : (
                            <div className="text-sm">
                                <p className="text-surface-600 dark:text-surface-300">Claim</p>
                                <p className="font-semibold wrap-anywhere">
                                    {fixed.claim_reference} · {fixed.property_address}
                                </p>
                            </div>
                        )}
                        {supplement ? (
                            <div className="text-sm">
                                <p className="text-surface-600 dark:text-surface-300">Type</p>
                                <p className="font-semibold">
                                    {typeLabel(form.data.type)} supplement
                                </p>
                            </div>
                        ) : (
                            <SelectField
                                name="type"
                                label="Type"
                                value={form.data.type || null}
                                onChange={(value) => setField('type', value ?? '')}
                                onBlur={() => touch('type')}
                                options={TYPE_OPTIONS}
                                placeholder="Choose a type"
                                error={errors.type}
                                disabled={form.processing}
                                required
                            />
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Lines</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <EstimateLines
                            lines={form.data.items}
                            onChange={(items) => setField('items', items)}
                            errorFor={fieldError}
                            disabled={form.processing}
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Totals</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-5">
                        <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                            <TextField {...rate('overhead_percent')} label="Overhead %" />
                            <TextField {...rate('profit_percent')} label="Profit %" />
                            <TextField
                                {...rate('tax_percent')}
                                label="Tax %"
                                hint="Taxable lines only."
                            />
                            {supplement ? null : (
                                <TextField {...rate('deductible')} label="Deductible" />
                            )}
                        </div>
                        <TextareaField
                            name="notes"
                            label="Note to the customer"
                            value={form.data.notes}
                            error={errors.notes}
                            disabled={form.processing}
                            onChange={(value) => setField('notes', value)}
                            onBlur={() => touch('notes')}
                            rows={3}
                            maxLength={5000}
                        />
                        <TotalsSummary
                            rows={[
                                { label: 'Subtotal', value: moneyFromCents(totals.subtotal) },
                                { label: 'Overhead', value: moneyFromCents(totals.overhead) },
                                { label: 'Profit', value: moneyFromCents(totals.profit) },
                                { label: 'Tax', value: moneyFromCents(totals.tax) },
                                {
                                    label: 'Replacement cost',
                                    value: moneyFromCents(totals.total),
                                    strong: true,
                                },
                                {
                                    label: 'Depreciation',
                                    value: moneyFromCents(totals.depreciation),
                                },
                                { label: 'Deductible', value: moneyFromCents(totals.deductible) },
                                {
                                    label: 'Net claim',
                                    value: moneyFromCents(totals.net),
                                    strong: true,
                                },
                            ]}
                        />
                    </CardContent>
                </Card>

                <StickyFormBar
                    summary={`${form.data.items.length} ${form.data.items.length === 1 ? 'line' : 'lines'} · ${moneyFromCents(totals.total)}`}
                    isDirty={form.isDirty}
                    processing={form.processing}
                    submitLabel={editing ? 'Save changes' : 'Create estimate'}
                    cancelLabel="Cancel"
                    onCancel={() => router.visit(estimateUrl(fixed?.uuid))}
                    idleLabel={editing ? 'Draft loaded' : 'New draft'}
                    idleTone="neutral"
                    processingLabel={editing ? 'Saving…' : 'Creating…'}
                />
            </form>

            <UnsavedChangesDialog guard={navigationGuard} />
        </>
    );
}
