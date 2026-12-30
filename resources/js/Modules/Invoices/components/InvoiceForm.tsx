/** The draft form: a new invoice of an approved estimate, or an edit of a draft. */
import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    DateField,
    FormAlert,
    FormErrorSummary,
    StickyFormBar,
    TextareaField,
    TextField,
    UnsavedChangesDialog,
} from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { useFocusOnRejection, useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import TotalsSummary from '@/Modules/Estimates/components/TotalsSummary';
import { moneyFromCents } from '@/Modules/Estimates/definitions';
import { invoiceUrl, type InvoiceDetail } from '../definitions';
import {
    draftInvoiceForm,
    invoicePayload,
    invoiceSchema,
    invoiceTotals,
    newIdempotencyKey,
    newInvoiceForm,
    type InvoiceFormData,
} from '../schemas/invoice';
import InvoiceLines from './InvoiceLines';

type InvoiceFormProps =
    /** The draft being edited; `onReload` starts again from the newest version of it. */
    | { invoice: InvoiceDetail; onReload: () => void; source?: never; today?: never }
    /** The claim and approved estimate a new invoice bills. */
    | {
          invoice?: never;
          onReload?: never;
          source: Modules.Invoices.Data.InvoiceSourceData;
          today: string;
      };

const LABELS: Record<string, string> = {
    claim_uuid: 'Claim',
    estimate_uuid: 'Estimate',
    invoice_date: 'Invoice date',
    bill_to_name: 'Bill to',
    bill_to_address: 'Billing address',
    bill_to_phone: 'Phone',
    bill_to_email: 'Email',
    date_received: 'Date received',
    date_inspected: 'Date inspected',
    date_entered: 'Date entered',
    price_list_code: 'Price list',
    notes: 'Note to the customer',
    overhead_percent: 'Overhead',
    profit_percent: 'Profit',
    tax_percent: 'Tax',
    amount_paid: 'Amount paid',
    items: 'Lines',
    status: 'Status',
    updated_at: 'Invoice',
};

const LINE_LABELS: Record<string, string> = {
    service_date: 'service date',
    service_name: 'item',
    description: 'description',
    unit: 'unit',
    quantity: 'quantity',
    rate: 'rate',
};

/** "items.2.rate" reads as "Line 3 rate". */
const lineLabels = (keys: readonly string[]): Record<string, string> =>
    Object.fromEntries(
        keys.flatMap((key) => {
            const [root, index, field] = key.split('.');

            return root === 'items' && field !== undefined
                ? [[key, `Line ${Number(index) + 1} ${LINE_LABELS[field] ?? field}`]]
                : [];
        }),
    );

export default function InvoiceForm({ invoice, onReload, source, today }: InvoiceFormProps) {
    const editing = invoice !== undefined;
    const [initial] = useState<InvoiceFormData>(() =>
        invoice === undefined ? newInvoiceForm(source, today) : draftInvoiceForm(invoice),
    );
    const {
        form,
        errors,
        nestedErrors,
        fieldError,
        submit,
        submitAttempts,
        touch,
        setField,
        setFieldAt,
    } = useZodForm<InvoiceFormData>({ initial, schema: invoiceSchema });
    const [submitError, setSubmitError] = useState<string | null>(null);
    // One per screen: submitting again after a lost answer finds the invoice it already made.
    const [idempotencyKey] = useState(newIdempotencyKey);
    // The version the typing started from. A newer one is reported, never taken over it.
    const [seenAt] = useState(() => invoice?.summary.updated_at ?? null);
    const stale = invoice !== undefined && invoice.summary.updated_at !== seenAt;
    const alertsRef = useRef<HTMLDivElement>(null);

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    useFocusOnRejection(form.processing, alertsRef);

    // A line's own message replaces the general "Lines" one.
    const summaryErrors = { ...errors, ...nestedErrors };

    if (Object.keys(nestedErrors).length > 0) {
        delete summaryErrors.items;
    }

    // The conflict has its own message below, with the way out of it.
    if (stale) {
        delete summaryErrors.updated_at;
    }

    const totals = invoiceTotals(form.data);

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
                'The invoice could not be saved. Try again.',
            );
            const options = {
                preserveScroll: true,
                preserveState: 'errors',
                onHttpException,
                onNetworkError,
            } as const;

            form.transform((data) =>
                invoicePayload(
                    data,
                    invoice === undefined
                        ? {
                              claim_uuid: source.claim_uuid,
                              estimate_uuid: source.estimate_uuid,
                              idempotency_key: idempotencyKey,
                          }
                        : { updated_at: seenAt },
                ),
            );

            if (invoice === undefined) {
                form.post(invoiceUrl(), options);

                return;
            }

            form.put(invoiceUrl(invoice.summary.uuid), options);
        });
    };

    type Key = Exclude<keyof InvoiceFormData, 'items'>;

    const field = (key: Key, label: string) => ({
        name: key,
        label,
        value: form.data[key],
        error: errors[key],
        disabled: form.processing,
        onBlur: () => touch(key),
        onChange: (value: string) => setField(key, value),
    });

    const date = (
        key: 'invoice_date' | 'date_received' | 'date_inspected' | 'date_entered',
        label: string,
    ) => (
        <DateField
            name={key}
            label={label}
            value={form.data[key] || null}
            error={errors[key]}
            disabled={form.processing}
            onBlur={() => touch(key)}
            onChange={(value) => setField(key, value ?? '')}
            required={key === 'invoice_date'}
        />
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
                    {stale ? (
                        <div className="flex flex-col items-start gap-2">
                            <FormAlert message="Someone else saved this invoice after you opened it. Your changes are still here, but they cannot be saved over theirs." />
                            <Button type="button" variant="outline" onClick={onReload}>
                                Discard mine and load their version
                            </Button>
                        </div>
                    ) : null}
                    <FormErrorSummary
                        errors={summaryErrors}
                        labels={{ ...LABELS, ...lineLabels(Object.keys(summaryErrors)) }}
                        submitAttempts={submitAttempts}
                    />
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Bill to</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-5 lg:grid-cols-2">
                        <TextField {...field('bill_to_name', 'Name')} required maxLength={255} />
                        <TextField
                            {...field('bill_to_address', 'Billing address')}
                            required
                            maxLength={1000}
                        />
                        <TextField {...field('bill_to_phone', 'Phone')} type="tel" maxLength={20} />
                        <TextField
                            {...field('bill_to_email', 'Email')}
                            type="email"
                            maxLength={255}
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Invoice details</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {date('invoice_date', 'Invoice date')}
                        {date('date_received', 'Date received')}
                        {date('date_inspected', 'Date inspected')}
                        {date('date_entered', 'Date entered')}
                        <TextField {...field('price_list_code', 'Price list')} maxLength={50} />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Lines</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <InvoiceLines
                            lines={form.data.items}
                            onChange={(items, changed) =>
                                changed === undefined
                                    ? setField('items', items)
                                    : setFieldAt('items', items, changed)
                            }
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
                            <TextField
                                {...field('overhead_percent', 'Overhead %')}
                                inputMode="decimal"
                            />
                            <TextField
                                {...field('profit_percent', 'Profit %')}
                                inputMode="decimal"
                            />
                            <TextField
                                {...field('tax_percent', 'Tax %')}
                                inputMode="decimal"
                                hint="Taxable lines only."
                            />
                            <TextField
                                {...field('amount_paid', 'Amount paid')}
                                inputMode="decimal"
                                hint="Already received, such as a deposit."
                            />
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
                                    label: 'Total',
                                    value: moneyFromCents(totals.total),
                                    strong: true,
                                },
                                { label: 'Paid', value: moneyFromCents(totals.paid) },
                                {
                                    label: 'Balance due',
                                    value: moneyFromCents(totals.balanceDue),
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
                    submitLabel={editing ? 'Save changes' : 'Create invoice'}
                    // A new invoice starts as a copy of the estimate: billing it unchanged is normal.
                    allowCleanSubmit={!editing}
                    cancelLabel="Cancel"
                    onCancel={() => router.visit(invoiceUrl(invoice?.summary.uuid))}
                    idleLabel={editing ? 'Draft loaded' : 'New draft'}
                    idleTone="neutral"
                    processingLabel={editing ? 'Saving…' : 'Creating…'}
                />
            </form>

            <UnsavedChangesDialog guard={navigationGuard} />
        </>
    );
}
