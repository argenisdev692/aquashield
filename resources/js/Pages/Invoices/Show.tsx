/** One invoice: its lines, its balance and the moves its status allows. */
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Ban,
    CircleDollarSign,
    Download,
    Pencil,
    RotateCcw,
    Send,
    Trash2,
    Undo2,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { FormAlert } from '@/Components/Forms';
import NotSet from '@/Components/NotSet';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/date';
import { interruptibleWriteHandlers } from '@/lib/inertia-errors';
import { useRecordWrites } from '@/lib/record-writes';
import TotalsSummary from '@/Modules/Estimates/components/TotalsSummary';
import { estimateUrl, money } from '@/Modules/Estimates/definitions';
import InvoiceStatusTag from '@/Modules/Invoices/components/InvoiceStatusTag';
import { day, invoiceUrl, type InvoiceDetail } from '@/Modules/Invoices/definitions';
import { useInvoicePdf } from '@/Modules/Invoices/hooks/useInvoicePdf';

interface Props {
    invoice: InvoiceDetail;
    canUpdate: boolean;
    canSend: boolean;
    canReopen: boolean;
    canPay: boolean;
    canCancel: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canViewClaim: boolean;
    canViewEstimate: boolean;
}

type Move = 'send' | 'reopen' | 'pay' | 'cancel';

const MUTED = 'text-surface-600 dark:text-surface-300';
const LINK =
    'rounded-sm font-semibold text-aq-accent-text underline-offset-4 transition-colors duration-150 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none';

/** The two moves that cannot be undone are asked twice. */
const DECISIONS = {
    pay: {
        title: 'Mark this invoice as paid?',
        description: 'The whole balance is recorded as received. This is final.',
        label: 'Mark as paid',
        variant: 'default',
    },
    cancel: {
        title: 'Cancel this invoice?',
        description: 'Nothing is owed on it afterwards. This is final.',
        label: 'Cancel invoice',
        variant: 'destructive',
    },
} as const;

function Fact({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div>
            <dt className={`text-xs font-medium ${MUTED}`}>{label}</dt>
            <dd className="mt-1 text-sm wrap-anywhere">{children}</dd>
        </div>
    );
}

export default function InvoicesShow({
    invoice,
    canUpdate,
    canSend,
    canReopen,
    canPay,
    canCancel,
    canDelete,
    canRestore,
    canViewClaim,
    canViewEstimate,
}: Props) {
    const { summary } = invoice;
    const title = `Invoice ${summary.number}`;
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const writes = useRecordWrites(invoiceUrl, 'invoice');
    const pdf = useInvoicePdf();
    const [moving, setMoving] = useState<Move | null>(null);
    const [moveError, setMoveError] = useState<string | null>(null);
    const [decision, setDecision] = useState<'pay' | 'cancel' | null>(null);
    const [confirmingDelete, setConfirmingDelete] = useState(false);
    // A move takes its own button away: focus lands on the status card.
    const [moved, setMoved] = useState(false);
    const statusRef = useRef<HTMLElement>(null);
    const focusStatus = (): void => statusRef.current?.focus();
    const busy = moving !== null || writes.writePending || writes.deletePending;

    const move = (to: Move): void => {
        if (busy) {
            return;
        }

        setMoving(to);
        setMoveError(null);
        setMoved(false);
        router.post(
            invoiceUrl(summary.uuid, `/${to}`),
            // The version on screen: a newer one is refused, not overwritten.
            { updated_at: summary.updated_at },
            {
                preserveScroll: true,
                ...interruptibleWriteHandlers(setMoveError),
                onSuccess: () => {
                    setMoved(true);
                    setDecision(null);
                    focusStatus();
                },
                onError: () => setDecision(null),
                onFinish: () => setMoving(null),
            },
        );
    };

    const refusal = errors?.status ?? errors?.updated_at ?? null;

    return (
        <AppLayout
            title={title}
            breadcrumb={[{ label: 'Invoices', href: invoiceUrl() }, { label: summary.number }]}
        >
            <Head title={title} />

            <div className="flex flex-col gap-4">
                <div className="flex flex-wrap items-center gap-2">
                    {canUpdate ? (
                        <Button
                            render={<Link href={invoiceUrl(summary.uuid, '/edit')} />}
                            nativeButton={false}
                        >
                            <Pencil className="size-4" aria-hidden="true" />
                            Edit
                        </Button>
                    ) : null}
                    {canSend ? (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            onClick={() => move('send')}
                        >
                            <Send className="size-4" aria-hidden="true" />
                            {moving === 'send' ? 'Sending…' : 'Mark as sent'}
                        </Button>
                    ) : null}
                    {canPay ? (
                        <Button type="button" disabled={busy} onClick={() => setDecision('pay')}>
                            <CircleDollarSign className="size-4" aria-hidden="true" />
                            Mark as paid
                        </Button>
                    ) : null}
                    {canReopen ? (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            onClick={() => move('reopen')}
                        >
                            <Undo2 className="size-4" aria-hidden="true" />
                            {moving === 'reopen' ? 'Reopening…' : 'Reopen as draft'}
                        </Button>
                    ) : null}
                    {canCancel ? (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            onClick={() => setDecision('cancel')}
                        >
                            <Ban className="size-4" aria-hidden="true" />
                            Cancel invoice
                        </Button>
                    ) : null}
                    {summary.deleted_at === null ? (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={pdf.pending}
                            focusableWhenDisabled
                            aria-busy={pdf.pending || undefined}
                            onClick={() => pdf.download(summary.uuid, summary.number)}
                        >
                            <Download className="size-4" aria-hidden="true" />
                            {pdf.pending ? 'Preparing PDF…' : 'Download PDF'}
                        </Button>
                    ) : null}
                    {canRestore ? (
                        <Button
                            type="button"
                            disabled={busy}
                            onClick={() => writes.restore(summary.uuid, focusStatus)}
                        >
                            <RotateCcw className="size-4" aria-hidden="true" />
                            Restore
                        </Button>
                    ) : null}
                    {canDelete ? (
                        <Button
                            type="button"
                            variant="ghost"
                            disabled={busy}
                            onClick={() => {
                                writes.clearErrors();
                                setMoved(false);
                                setConfirmingDelete(true);
                            }}
                        >
                            <Trash2 className="size-4 text-aq-danger-strong" aria-hidden="true" />
                            Delete
                        </Button>
                    ) : null}
                </div>

                {/* An open decision dialog reports its own failure: one alert, not two. */}
                <FormAlert
                    message={decision === null ? (moveError ?? writes.writeError ?? refusal) : null}
                />
                <FormAlert message={pdf.error} />

                <section
                    ref={statusRef}
                    tabIndex={-1}
                    aria-label="Invoice details"
                    className="rounded-xl transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
                >
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex flex-wrap items-center gap-2">
                                {summary.bill_to_name}
                                <InvoiceStatusTag status={summary.status} />
                                {summary.deleted_at === null ? null : (
                                    <Tag variant="destructive">Deleted</Tag>
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                                <Fact label="Claim">
                                    {canViewClaim ? (
                                        <Link
                                            href={`/claims/${summary.claim_uuid}`}
                                            className={LINK}
                                        >
                                            {summary.claim_reference}
                                        </Link>
                                    ) : (
                                        summary.claim_reference
                                    )}
                                </Fact>
                                <Fact label="Estimate">
                                    {canViewEstimate ? (
                                        <Link
                                            href={estimateUrl(summary.estimate_uuid)}
                                            className={LINK}
                                        >
                                            {summary.estimate_number}
                                        </Link>
                                    ) : (
                                        summary.estimate_number
                                    )}
                                </Fact>
                                <Fact label="Invoice date">{day(summary.invoice_date)}</Fact>
                                <Fact label="Property">{summary.property_address}</Fact>
                                <Fact label="Billing address">{invoice.bill_to_address}</Fact>
                                <Fact label="Phone">{invoice.bill_to_phone ?? <NotSet />}</Fact>
                                <Fact label="Email">{invoice.bill_to_email ?? <NotSet />}</Fact>
                                <Fact label="Created">
                                    {formatDateTime(summary.created_at) || '—'} by{' '}
                                    {summary.created_by}
                                </Fact>
                                {invoice.sent_at === null ? null : (
                                    <Fact label="Sent">{formatDateTime(invoice.sent_at)}</Fact>
                                )}
                                {invoice.paid_at === null ? null : (
                                    <Fact label="Paid">{formatDateTime(invoice.paid_at)}</Fact>
                                )}
                            </dl>
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader>
                        <CardTitle>Claim at invoicing</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                            <Fact label="Insurer">{invoice.insurance_company ?? <NotSet />}</Fact>
                            <Fact label="Claim number">{invoice.claim_number ?? <NotSet />}</Fact>
                            <Fact label="Policy number">{invoice.policy_number ?? <NotSet />}</Fact>
                            <Fact label="Date of loss">
                                {day(invoice.date_of_loss) || <NotSet />}
                            </Fact>
                            <Fact label="Type of loss">{invoice.type_of_loss ?? <NotSet />}</Fact>
                            <Fact label="Date received">
                                {day(invoice.date_received) || <NotSet />}
                            </Fact>
                            <Fact label="Date inspected">
                                {day(invoice.date_inspected) || <NotSet />}
                            </Fact>
                            <Fact label="Date entered">
                                {day(invoice.date_entered) || <NotSet />}
                            </Fact>
                            <Fact label="Price list">{invoice.price_list_code ?? <NotSet />}</Fact>
                        </dl>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Lines</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-5">
                        {invoice.items.length === 0 ? (
                            <p className={`text-sm ${MUTED}`}>No lines yet.</p>
                        ) : (
                            // A wide table scrolls; a keyboard has to reach the scroller.
                            <section
                                // oxlint-disable-next-line jsx-a11y/no-noninteractive-tabindex
                                tabIndex={0}
                                aria-label="Invoice lines"
                                className="overflow-x-auto rounded-sm transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
                            >
                                <table className="w-full min-w-xl text-sm tabular-nums">
                                    <thead>
                                        <tr className={`text-xs ${MUTED}`}>
                                            <th
                                                scope="col"
                                                className="py-2 text-left font-semibold"
                                            >
                                                Product or service
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-left font-semibold"
                                            >
                                                Date
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-right font-semibold"
                                            >
                                                Quantity
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-right font-semibold"
                                            >
                                                Rate
                                            </th>
                                            <th
                                                scope="col"
                                                className="py-2 text-right font-semibold"
                                            >
                                                Amount
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {invoice.items.map((item) => (
                                            <tr
                                                key={item.uuid}
                                                className="border-t border-aq-content-line align-top"
                                            >
                                                <th
                                                    scope="row"
                                                    className="py-2 text-left font-medium"
                                                >
                                                    {item.service_name}
                                                    {item.taxable ? (
                                                        <span className={`ms-2 text-xs ${MUTED}`}>
                                                            Taxable
                                                        </span>
                                                    ) : null}
                                                    {item.description === null ? null : (
                                                        <span
                                                            className={`block text-xs font-normal whitespace-pre-line ${MUTED}`}
                                                        >
                                                            {item.description}
                                                        </span>
                                                    )}
                                                </th>
                                                <td className="px-3 py-2 whitespace-nowrap">
                                                    {day(item.service_date ?? summary.invoice_date)}
                                                </td>
                                                <td className="px-3 py-2 text-right whitespace-nowrap">
                                                    {item.quantity} {item.unit}
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    {money(item.rate)}
                                                </td>
                                                <td className="py-2 text-right font-semibold">
                                                    {money(item.amount)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </section>
                        )}

                        <TotalsSummary
                            rows={[
                                { label: 'Subtotal', value: money(invoice.subtotal) },
                                {
                                    label: `Overhead (${invoice.overhead_percent}%)`,
                                    value: money(invoice.overhead),
                                },
                                {
                                    label: `Profit (${invoice.profit_percent}%)`,
                                    value: money(invoice.profit),
                                },
                                {
                                    label: `Tax (${invoice.tax_percent}%)`,
                                    value: money(invoice.tax),
                                },
                                { label: 'Total', value: money(summary.total), strong: true },
                                { label: 'Paid', value: money(summary.amount_paid) },
                                {
                                    label: 'Balance due',
                                    value: money(summary.balance_due),
                                    strong: true,
                                },
                            ]}
                        />

                        {invoice.notes === null ? null : (
                            <div>
                                <h3 className={`text-xs font-medium ${MUTED}`}>
                                    Note to the customer
                                </h3>
                                <p className="mt-1 text-sm wrap-anywhere whitespace-pre-line">
                                    {invoice.notes}
                                </p>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>

            <CrudDialog
                open={decision !== null}
                onOpenChange={(open) => {
                    if (!open && moving === null) {
                        setDecision(null);
                    }
                }}
                title={DECISIONS[decision ?? 'pay'].title}
                description={DECISIONS[decision ?? 'pay'].description}
                confirmLabel={DECISIONS[decision ?? 'pay'].label}
                confirmVariant={DECISIONS[decision ?? 'pay'].variant}
                loading={moving !== null}
                error={moveError}
                finalFocus={moved ? statusRef : undefined}
                onConfirm={() => {
                    if (decision !== null) {
                        move(decision);
                    }
                }}
            >
                <p className={`text-sm ${MUTED}`}>
                    {summary.number} · balance {money(summary.balance_due)}
                </p>
            </CrudDialog>

            <CrudDialog
                open={confirmingDelete}
                onOpenChange={(open) => {
                    if (!open && !writes.deletePending) {
                        setConfirmingDelete(false);
                    }
                }}
                title="Delete invoice?"
                description="The invoice is soft-deleted and can be restored later."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={writes.deletePending}
                error={writes.deleteError}
                finalFocus={moved ? statusRef : undefined}
                onConfirm={() =>
                    writes.remove(summary.uuid, () => {
                        setMoved(true);
                        setConfirmingDelete(false);
                    })
                }
            >
                <p className={`text-sm ${MUTED}`}>{summary.number}</p>
            </CrudDialog>
        </AppLayout>
    );
}
