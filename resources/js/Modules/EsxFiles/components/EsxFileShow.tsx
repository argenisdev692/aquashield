import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Download, Loader2, Pencil, RotateCcw, Trash2 } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import NotSet from '@/Components/NotSet';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import { formatDateTime } from '@/lib/date';
import { formatBytes } from '@/lib/files';
import { interruptibleWriteHandlers } from '@/lib/inertia-errors';
import { esxFileDownloadUrl, esxFileUrl, ESX_FILES, isDeleted, type EsxFile } from '../definitions';
import AssignmentsCard from './AssignmentsCard';

type Option = Shared.Application.DTOs.SelectOptionData;

export interface EsxFileShowProps {
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canAssign: boolean;
    /** Present only when `canAssign`. */
    publicAdjusters?: Option[];
}

const NO_ADJUSTERS: Option[] = [];

function Detail({
    label,
    wide = false,
    children,
}: {
    label: string;
    wide?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div className={wide ? 'sm:col-span-2' : undefined}>
            <dt className="text-xs font-medium tracking-wide text-surface-500 dark:text-surface-300">
                {label}
            </dt>
            <dd className="mt-1 text-sm break-words whitespace-pre-wrap">{children}</dd>
        </div>
    );
}

function ReadOnlySharing({ file }: { file: EsxFile }) {
    const assignees = file.assignees;

    return (
        <Card>
            <CardHeader>
                <CardTitle>Shared with</CardTitle>
                <CardDescription>
                    {assignees === null
                        ? 'Its owner shared this file with you. You can open and download it while it is active.'
                        : 'Public adjusters who can open and download this file.'}
                </CardDescription>
            </CardHeader>
            {assignees === null ? null : (
                <CardContent>
                    {assignees.length === 0 ? (
                        <p className="text-sm text-surface-600 dark:text-surface-300">
                            Not shared with anyone.
                        </p>
                    ) : (
                        <ul className="flex flex-wrap gap-2">
                            {assignees.map((assignee) => (
                                <li key={assignee.value}>
                                    <Tag variant="outline">{assignee.label}</Tag>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            )}
        </Card>
    );
}

export default function EsxFileShow({
    file,
    canUpdate,
    canDelete,
    canRestore,
    canAssign,
    publicAdjusters = NO_ADJUSTERS,
}: EsxFileShowProps & { file: EsxFile }) {
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deletePending, setDeletePending] = useState(false);
    const [restorePending, setRestorePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const [actionError, setActionError] = useState<string | null>(null);
    const headingId = useId();
    const detailsRef = useRef<HTMLElement>(null);
    // Delete and Restore replace each other, so focus needs somewhere that stays.
    const [wasDeleted, setWasDeleted] = useState(false);
    const deleted = isDeleted(file);

    const confirmDelete = (): void => {
        if (deletePending) {
            return;
        }

        setDeletePending(true);
        setDeleteError(null);
        router.delete(esxFileUrl(file.uuid), {
            preserveScroll: true,
            ...interruptibleWriteHandlers(
                setDeleteError,
                `The ${ESX_FILES.singular} could not be deleted. Try again.`,
            ),
            onSuccess: () => {
                setWasDeleted(true);
                setDeleteOpen(false);
            },
            onFinish: () => setDeletePending(false),
        });
    };

    const restore = (): void => {
        if (restorePending) {
            return;
        }

        setRestorePending(true);
        setActionError(null);
        router.patch(
            esxFileUrl(file.uuid, '/restore'),
            {},
            {
                preserveScroll: true,
                ...interruptibleWriteHandlers(setActionError),
                onSuccess: () => detailsRef.current?.focus(),
                onFinish: () => setRestorePending(false),
            },
        );
    };

    return (
        <div className="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    render={<Link href={esxFileUrl()} />}
                    nativeButton={false}
                    variant="outline"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    {ESX_FILES.title}
                </Button>
                {/* A plain anchor: it answers with a redirect to the file, which an Inertia visit would break. */}
                {deleted ? null : (
                    <Button
                        render={<a href={esxFileDownloadUrl(file)} />}
                        nativeButton={false}
                        variant="outline"
                    >
                        <Download className="size-4" aria-hidden="true" />
                        Download
                    </Button>
                )}
                {canUpdate && !deleted ? (
                    <Button
                        render={<Link href={esxFileUrl(file.uuid, '/edit')} />}
                        nativeButton={false}
                    >
                        <Pencil className="size-4" aria-hidden="true" />
                        Edit
                    </Button>
                ) : null}
                {canRestore && deleted ? (
                    <Button
                        type="button"
                        onClick={restore}
                        disabled={restorePending}
                        aria-busy={restorePending || undefined}
                    >
                        {restorePending ? (
                            <Loader2
                                className="size-4 animate-spin motion-reduce:animate-none"
                                aria-hidden="true"
                            />
                        ) : (
                            <RotateCcw className="size-4" aria-hidden="true" />
                        )}
                        {restorePending ? 'Restoring…' : 'Restore'}
                    </Button>
                ) : null}
                {canDelete && !deleted ? (
                    <Button
                        type="button"
                        variant="destructive"
                        onClick={() => {
                            setDeleteError(null);
                            setWasDeleted(false);
                            setDeleteOpen(true);
                        }}
                    >
                        <Trash2 className="size-4" aria-hidden="true" />
                        Delete
                    </Button>
                ) : null}
            </div>

            {actionError !== null ? (
                <p
                    role="alert"
                    className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                >
                    {actionError}
                </p>
            ) : null}

            <section
                ref={detailsRef}
                tabIndex={-1}
                aria-labelledby={headingId}
                className="rounded-xl transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
            >
                <Card>
                    <CardHeader>
                        <CardTitle id={headingId} className="flex flex-wrap items-center gap-2">
                            <span className="min-w-0 wrap-anywhere">{file.file_name}</span>
                            {deleted ? <Tag variant="destructive">Deleted</Tag> : null}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-5 sm:grid-cols-2">
                            <Detail label="Size">{formatBytes(file.file_size)}</Detail>
                            <Detail label="Uploaded by">
                                {file.uploader?.label ?? <NotSet />}
                            </Detail>
                            <Detail label="Uploaded">
                                {formatDateTime(file.created_at) || <NotSet />}
                            </Detail>
                            <Detail label="Updated">
                                {formatDateTime(file.updated_at) || <NotSet />}
                            </Detail>
                            {deleted ? (
                                <Detail label="Deleted">
                                    {formatDateTime(file.deleted_at) || <NotSet />}
                                </Detail>
                            ) : null}
                        </dl>
                    </CardContent>
                </Card>
            </section>

            {canAssign ? (
                // Keyed: another file must never inherit this one's draft.
                <AssignmentsCard key={file.uuid} file={file} adjusters={publicAdjusters} />
            ) : (
                <ReadOnlySharing file={file} />
            )}

            <CrudDialog
                open={deleteOpen}
                onOpenChange={(open) => {
                    if (!open && !deletePending) {
                        setDeleteOpen(false);
                    }
                }}
                title={`Delete ${ESX_FILES.singular}?`}
                description="The file is soft-deleted and can be restored later. Anyone it was shared with loses access until then."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={deletePending}
                error={deleteError}
                finalFocus={wasDeleted ? detailsRef : undefined}
                onConfirm={confirmDelete}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">{file.file_name}</p>
            </CrudDialog>
        </div>
    );
}
