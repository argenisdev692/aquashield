/**
 * FormHistory — every version of a payee's W-9, newest first, with only the
 * actions the server says the user may take on each one.
 *
 * What a user may do comes from `abilities`, computed by the policy per version.
 * The screen never infers a right from a status or a role; the server asks
 * again on every write.
 */
import { Link, router } from '@inertiajs/react';
import { FileCheck2, FileDown, Loader2, Pencil, PenLine, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { Button } from '@/Components/ui/button';
import { formatDateTime, formatIsoDate } from '@/lib/date';
import { interruptibleWriteHandlers } from '@/lib/inertia-errors';
import W9StatusTag from '@/Modules/TaxDocuments/components/W9StatusTag';
import { useW9Download } from '@/Modules/TaxDocuments/hooks/useW9Download';
import { formUrl, type W9Abilities, type W9Form } from '@/Modules/TaxDocuments/definitions';
import SignedCopyDialog from './SignedCopyDialog';

const MUTED = 'text-surface-600 dark:text-surface-300';

interface FormHistoryProps {
    forms: W9Form[];
    abilities: W9Abilities[];
    /** The zone the server counts the date of a scan in. */
    timeZone: string;
}

function describe(form: W9Form): string {
    if (form.status === 'draft') {
        return `Started ${formatDateTime(form.created_at)}`;
    }

    const signed = formatIsoDate(form.signed_on);
    const by = form.signed_by_name === null ? '' : ` by ${form.signed_by_name}`;

    return signed === '' ? `Started ${formatDateTime(form.created_at)}` : `Signed ${signed}${by}`;
}

export default function FormHistory({ forms, abilities, timeZone }: FormHistoryProps) {
    const rights = new Map(abilities.map((ability) => [ability.uuid, ability]));
    const { download, pendingUuid, error: downloadError } = useW9Download();
    const [pendingDelete, setPendingDelete] = useState<W9Form | null>(null);
    const [deletePending, setDeletePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    // A deleted version takes its trigger with it, which would leave focus on `<body>`.
    const [removed, setRemoved] = useState(false);
    const [scanFor, setScanFor] = useState<W9Form | null>(null);
    const [scanOpen, setScanOpen] = useState(false);
    // Each opening starts empty, even for the same version.
    const [scanKey, setScanKey] = useState(0);
    // A filed version loses its "File signed copy" button.
    const [filed, setFiled] = useState(false);
    const headingRef = useRef<HTMLHeadingElement>(null);

    const confirmDelete = (): void => {
        if (pendingDelete === null || deletePending) {
            return;
        }

        setDeletePending(true);
        setDeleteError(null);
        router.delete(formUrl(pendingDelete.uuid), {
            preserveScroll: true,
            ...interruptibleWriteHandlers(
                setDeleteError,
                'The draft could not be deleted. Try again.',
            ),
            onSuccess: () => {
                setRemoved(true);
                setPendingDelete(null);
            },
            onFinish: () => setDeletePending(false),
        });
    };

    return (
        <section aria-labelledby="w9-history" className="flex flex-col gap-4">
            <h2
                id="w9-history"
                ref={headingRef}
                tabIndex={-1}
                className="rounded-sm font-heading text-lg font-semibold text-surface-900 transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-0"
            >
                Versions
            </h2>

            {/* Always mounted, so a screen reader hears the change. */}
            <p role="status" className="sr-only">
                {pendingUuid === null ? '' : 'Preparing the PDF…'}
            </p>
            {downloadError === null ? null : (
                <p
                    role="alert"
                    className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                >
                    {downloadError}
                </p>
            )}

            {forms.length === 0 ? (
                <p className={`text-sm ${MUTED}`}>No W-9 has been started for this payee yet.</p>
            ) : (
                <ol className="flex flex-col gap-3">
                    {forms.map((form) => {
                        const can = rights.get(form.uuid);
                        const preparing = pendingUuid === form.uuid;

                        return (
                            <li
                                key={form.uuid}
                                className="flex flex-col gap-3 rounded-xl border border-aq-shell-line p-4"
                            >
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <h3 className="font-medium text-surface-900 dark:text-surface-0">
                                        Version {form.version}
                                    </h3>
                                    <W9StatusTag status={form.status} />
                                    <span className={`text-sm ${MUTED}`}>{describe(form)}</span>
                                </div>

                                {can === undefined ? null : (
                                    <div className="flex flex-wrap gap-2">
                                        {can.download ? (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={pendingUuid !== null}
                                                focusableWhenDisabled={preparing}
                                                className="aria-disabled:opacity-50"
                                                aria-busy={preparing || undefined}
                                                onClick={() => void download(form)}
                                            >
                                                {preparing ? (
                                                    <Loader2
                                                        className="size-4 animate-spin motion-reduce:animate-none"
                                                        aria-hidden="true"
                                                    />
                                                ) : (
                                                    <FileDown
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                )}
                                                {form.status === 'draft'
                                                    ? 'Preview PDF'
                                                    : 'Download PDF'}{' '}
                                                <span className="sr-only">
                                                    of version {form.version}
                                                </span>
                                            </Button>
                                        ) : null}
                                        {can.edit ? (
                                            <Button
                                                render={<Link href={formUrl(form.uuid, '/edit')} />}
                                                nativeButton={false}
                                                variant="outline"
                                                size="sm"
                                            >
                                                <Pencil className="size-4" aria-hidden="true" />
                                                Edit{' '}
                                                <span className="sr-only">
                                                    version {form.version}
                                                </span>
                                            </Button>
                                        ) : null}
                                        {can.sign ? (
                                            <Button
                                                render={<Link href={formUrl(form.uuid, '/sign')} />}
                                                nativeButton={false}
                                                size="sm"
                                            >
                                                <PenLine className="size-4" aria-hidden="true" />
                                                Sign on screen{' '}
                                                <span className="sr-only">
                                                    version {form.version}
                                                </span>
                                            </Button>
                                        ) : null}
                                        {can.file_signed_copy ? (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => {
                                                    setFiled(false);
                                                    setScanFor(form);
                                                    setScanKey((key) => key + 1);
                                                    setScanOpen(true);
                                                }}
                                            >
                                                <FileCheck2 className="size-4" aria-hidden="true" />
                                                File signed copy{' '}
                                                <span className="sr-only">
                                                    of version {form.version}
                                                </span>
                                            </Button>
                                        ) : null}
                                        {can.delete ? (
                                            <Button
                                                type="button"
                                                variant="destructive"
                                                size="sm"
                                                onClick={() => {
                                                    setDeleteError(null);
                                                    setRemoved(false);
                                                    setPendingDelete(form);
                                                }}
                                            >
                                                <Trash2 className="size-4" aria-hidden="true" />
                                                Delete{' '}
                                                <span className="sr-only">
                                                    draft version {form.version}
                                                </span>
                                            </Button>
                                        ) : null}
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ol>
            )}

            {scanFor === null ? null : (
                <SignedCopyDialog
                    key={scanKey}
                    open={scanOpen}
                    onOpenChange={setScanOpen}
                    onFiled={() => setFiled(true)}
                    finalFocus={filed ? headingRef : undefined}
                    form={scanFor}
                    timeZone={timeZone}
                />
            )}

            <CrudDialog
                open={pendingDelete !== null}
                onOpenChange={(open) => {
                    if (!open && !deletePending) {
                        setPendingDelete(null);
                    }
                }}
                title="Delete this draft?"
                description="Deleting a draft is permanent. The signed versions are never touched, and a new draft can be started afterwards."
                confirmLabel="Delete draft"
                confirmVariant="destructive"
                loading={deletePending}
                error={deleteError}
                finalFocus={removed ? headingRef : undefined}
                onConfirm={confirmDelete}
            >
                <p className={`text-sm ${MUTED}`}>
                    {pendingDelete === null ? null : `Version ${pendingDelete.version}`}
                </p>
            </CrudDialog>
        </section>
    );
}
