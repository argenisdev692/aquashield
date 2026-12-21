/** One estimate: its lines, its totals and the moves its status allows. */
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Check,
    Download,
    FilePlus2,
    Pencil,
    RotateCcw,
    Send,
    Trash2,
    Undo2,
    X,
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
import EstimateStatusTag from '@/Modules/Estimates/components/EstimateStatusTag';
import TotalsSummary from '@/Modules/Estimates/components/TotalsSummary';
import {
    estimateUrl,
    money,
    typeLabel,
    type EstimateDetail,
} from '@/Modules/Estimates/definitions';

interface Props {
    estimate: EstimateDetail;
    canUpdate: boolean;
    canSend: boolean;
    canReopen: boolean;
    /** Approve or reject a sent estimate. */
    canDecide: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canSupplement: boolean;
    canViewClaim: boolean;
}

type Move = 'send' | 'reopen' | 'approve' | 'reject';
type Item = EstimateDetail['items'][number];

const MUTED = 'text-surface-600 dark:text-surface-300';
const LINK =
    'rounded-sm font-semibold text-aq-accent-text underline-offset-4 transition-colors duration-150 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none';

/** The two decisions that are asked twice. */
const DECISIONS = {
    approve: {
        title: 'Approve this estimate?',
        description: 'Approval is final. Later work goes in a supplement.',
        label: 'Approve',
        variant: 'default',
    },
    reject: {
        title: 'Reject this estimate?',
        description: 'It can be reopened as a draft afterwards.',
        label: 'Reject',
        variant: 'destructive',
    },
} as const;

/** Consecutive lines of one section, in their order. */
function sections(items: readonly Item[]): { name: string | null; items: Item[] }[] {
    const groups: { name: string | null; items: Item[] }[] = [];

    for (const item of items) {
        const last = groups.at(-1);

        if (last !== undefined && last.name === item.section) {
            last.items.push(item);
        } else {
            groups.push({ name: item.section, items: [item] });
        }
    }

    return groups;
}

function Fact({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div>
            <dt className={`text-xs font-medium ${MUTED}`}>{label}</dt>
            <dd className="mt-1 text-sm wrap-anywhere">{children}</dd>
        </div>
    );
}

export default function EstimatesShow({
    estimate,
    canUpdate,
    canSend,
    canReopen,
    canDecide,
    canDelete,
    canRestore,
    canSupplement,
    canViewClaim,
}: Props) {
    const { summary } = estimate;
    const title = `Estimate ${summary.number}`;
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const writes = useRecordWrites(estimateUrl, 'estimate');
    const [moving, setMoving] = useState<Move | null>(null);
    const [moveError, setMoveError] = useState<string | null>(null);
    const [decision, setDecision] = useState<'approve' | 'reject' | null>(null);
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
            estimateUrl(summary.uuid, `/${to}`),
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
            breadcrumb={[{ label: 'Estimates', href: estimateUrl() }, { label: summary.number }]}
        >
            <Head title={title} />

            <div className="flex flex-col gap-4">
                <div className="flex flex-wrap items-center gap-2">
                    {canUpdate ? (
                        <Button
                            render={<Link href={estimateUrl(summary.uuid, '/edit')} />}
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
                    {canDecide ? (
                        <>
                            <Button
                                type="button"
                                disabled={busy}
                                onClick={() => setDecision('approve')}
                            >
                                <Check className="size-4" aria-hidden="true" />
                                Approve
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                                onClick={() => setDecision('reject')}
                            >
                                <X className="size-4" aria-hidden="true" />
                                Reject
                            </Button>
                        </>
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
                    {canSupplement ? (
                        <Button
                            variant="outline"
                            render={
                                <Link
                                    href={estimateUrl(undefined, `/create?parent=${summary.uuid}`)}
                                />
                            }
                            nativeButton={false}
                        >
                            <FilePlus2 className="size-4" aria-hidden="true" />
                            Add supplement
                        </Button>
                    ) : null}
                    {summary.deleted_at === null ? (
                        // A file, not a page: a plain anchor, so Inertia does not visit it.
                        <Button
                            variant="outline"
                            render={<a href={estimateUrl(summary.uuid, '/pdf')} download />}
                            nativeButton={false}
                        >
                            <Download className="size-4" aria-hidden="true" />
                            Download PDF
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

                <section
                    ref={statusRef}
                    tabIndex={-1}
                    aria-label="Estimate details"
                    className="rounded-xl transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
                >
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex flex-wrap items-center gap-2">
                                {typeLabel(summary.type)}
                                {summary.parent_uuid === null ? '' : ' supplement'}
                                <EstimateStatusTag status={summary.status} />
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
                                <Fact label="Customer">{summary.claimant ?? <NotSet />}</Fact>
                                <Fact label="Property">{summary.property_address}</Fact>
                                <Fact label="Created">
                                    {formatDateTime(summary.created_at) || '—'} by{' '}
                                    {summary.created_by}
                                </Fact>
                                {estimate.sent_at === null ? null : (
                                    <Fact label="Sent">{formatDateTime(estimate.sent_at)}</Fact>
                                )}
                                {estimate.decided_at === null ? null : (
                                    <Fact label="Decided">
                                        {formatDateTime(estimate.decided_at)}
                                        {estimate.decided_by === null
                                            ? ''
                                            : ` by ${estimate.decided_by}`}
                                    </Fact>
                                )}
                                {summary.parent_uuid === null ? null : (
                                    <Fact label="Supplements">
                                        <Link
                                            href={estimateUrl(summary.parent_uuid)}
                                            className={LINK}
                                        >
                                            Original estimate
                                        </Link>
                                    </Fact>
                                )}
                            </dl>
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader>
                        <CardTitle>Lines</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-5">
                        {estimate.items.length === 0 ? (
                            <p className={`text-sm ${MUTED}`}>No lines yet.</p>
                        ) : (
                            // A wide table scrolls; a keyboard has to reach the scroller.
                            <section
                                // oxlint-disable-next-line jsx-a11y/no-noninteractive-tabindex
                                tabIndex={0}
                                aria-label="Estimate lines"
                                className="overflow-x-auto rounded-sm transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
                            >
                                <table className="w-full min-w-xl text-sm tabular-nums">
                                    <thead>
                                        <tr className={`text-xs ${MUTED}`}>
                                            <th
                                                scope="col"
                                                className="py-2 text-left font-semibold"
                                            >
                                                Item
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
                                                Unit price
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-right font-semibold"
                                            >
                                                Depreciation
                                            </th>
                                            <th
                                                scope="col"
                                                className="py-2 text-right font-semibold"
                                            >
                                                Amount
                                            </th>
                                        </tr>
                                    </thead>
                                    {sections(estimate.items).map((group) => (
                                        <tbody key={group.items[0]?.uuid}>
                                            {group.name === null ? null : (
                                                <tr>
                                                    <th
                                                        scope="rowgroup"
                                                        colSpan={5}
                                                        className="border-t border-aq-content-line pt-3 pb-1 text-left text-base font-bold"
                                                    >
                                                        {group.name}
                                                    </th>
                                                </tr>
                                            )}
                                            {group.items.map((item) => (
                                                <tr
                                                    key={item.uuid}
                                                    className="border-t border-aq-content-line align-top"
                                                >
                                                    <th
                                                        scope="row"
                                                        className="py-2 text-left font-medium"
                                                    >
                                                        {item.name}
                                                        {item.taxable ? (
                                                            <span
                                                                className={`ms-2 text-xs ${MUTED}`}
                                                            >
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
                                                    <td className="px-3 py-2 text-right whitespace-nowrap">
                                                        {item.quantity} {item.unit}
                                                    </td>
                                                    <td className="px-3 py-2 text-right">
                                                        {money(item.unit_price)}
                                                    </td>
                                                    <td className="px-3 py-2 text-right">
                                                        {money(item.depreciation)}
                                                    </td>
                                                    <td className="py-2 text-right font-semibold">
                                                        {money(item.amount)}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    ))}
                                </table>
                            </section>
                        )}

                        <TotalsSummary
                            rows={[
                                { label: 'Subtotal', value: money(estimate.subtotal) },
                                {
                                    label: `Overhead (${estimate.overhead_percent}%)`,
                                    value: money(estimate.overhead),
                                },
                                {
                                    label: `Profit (${estimate.profit_percent}%)`,
                                    value: money(estimate.profit),
                                },
                                {
                                    label: `Tax (${estimate.tax_percent}%)`,
                                    value: money(estimate.tax),
                                },
                                {
                                    label: 'Replacement cost',
                                    value: money(estimate.total),
                                    strong: true,
                                },
                                { label: 'Depreciation', value: money(estimate.depreciation) },
                                {
                                    label: 'Actual cash value',
                                    value: money(estimate.actual_cash_value),
                                },
                                { label: 'Deductible', value: money(estimate.deductible) },
                                { label: 'Net claim', value: money(estimate.net), strong: true },
                            ]}
                        />

                        {estimate.notes === null ? null : (
                            <div>
                                <h3 className={`text-xs font-medium ${MUTED}`}>
                                    Note to the customer
                                </h3>
                                <p className="mt-1 text-sm wrap-anywhere whitespace-pre-line">
                                    {estimate.notes}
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
                title={DECISIONS[decision ?? 'approve'].title}
                description={DECISIONS[decision ?? 'approve'].description}
                confirmLabel={DECISIONS[decision ?? 'approve'].label}
                confirmVariant={DECISIONS[decision ?? 'approve'].variant}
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
                    {summary.number} · {money(estimate.total)}
                </p>
            </CrudDialog>

            <CrudDialog
                open={confirmingDelete}
                onOpenChange={(open) => {
                    if (!open && !writes.deletePending) {
                        setConfirmingDelete(false);
                    }
                }}
                title="Delete estimate?"
                description="The estimate is soft-deleted and can be restored later."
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
