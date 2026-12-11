import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Download, FileText, Loader2, Pencil, RotateCcw, Trash2 } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import NotSet from '@/Components/NotSet';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import { formatDateTime } from '@/lib/date';
import { interruptibleWriteHandlers } from '@/lib/inertia-errors';
import {
    isHtmlTemplate,
    templateDownloadUrl,
    templatePdfUrl,
    templateUrl,
    type Template,
    type TemplateDefinition,
} from '../definitions';

export interface TemplateShowProps {
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
}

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

export default function TemplateShow({
    definition,
    template,
    canUpdate,
    canDelete,
    canRestore,
}: TemplateShowProps & { definition: TemplateDefinition; template: Template }) {
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deletePending, setDeletePending] = useState(false);
    const [restorePending, setRestorePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const [actionError, setActionError] = useState<string | null>(null);
    const headingId = useId();
    const detailsRef = useRef<HTMLElement>(null);
    // Delete and Restore replace each other, so focus needs somewhere that stays.
    const [wasDeleted, setWasDeleted] = useState(false);
    const deleted = template.deleted_at !== null;
    const owner = definition.owner;

    const confirmDelete = (): void => {
        if (deletePending) {
            return;
        }

        setDeletePending(true);
        setDeleteError(null);
        router.delete(templateUrl(definition, template.uuid), {
            preserveScroll: true,
            ...interruptibleWriteHandlers(
                setDeleteError,
                `The ${definition.singular} could not be deleted. Try again.`,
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
            templateUrl(definition, template.uuid, '/restore'),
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
        <div className="flex flex-col gap-6">
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    render={<Link href={templateUrl(definition)} />}
                    nativeButton={false}
                    variant="outline"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    {definition.title}
                </Button>
                {/* Plain anchors: both answer with a file, which an Inertia visit would break. */}
                {deleted ? null : (
                    <Button
                        render={<a href={templateDownloadUrl(definition, template)} />}
                        nativeButton={false}
                        variant="outline"
                    >
                        <Download className="size-4" aria-hidden="true" />
                        Download
                    </Button>
                )}
                {!deleted && isHtmlTemplate(template) ? (
                    <Button
                        render={
                            <a
                                href={templatePdfUrl(definition, template)}
                                target="_blank"
                                rel="noopener noreferrer"
                            />
                        }
                        nativeButton={false}
                        variant="outline"
                    >
                        <FileText className="size-4" aria-hidden="true" />
                        Open as PDF
                        <span className="sr-only"> (opens in a new tab)</span>
                    </Button>
                ) : null}
                {canUpdate && !deleted ? (
                    <Button
                        render={<Link href={templateUrl(definition, template.uuid, '/edit')} />}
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
                            <span className="min-w-0 wrap-anywhere">{template.template_name}</span>
                            {deleted ? <Tag variant="destructive">Deleted</Tag> : null}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-5 sm:grid-cols-2">
                            <Detail label="Type">{template.template_type}</Detail>
                            {owner === null ? null : (
                                <Detail label={owner.label}>
                                    {owner.of(template)?.label ?? <NotSet />}
                                </Detail>
                            )}
                            <Detail label="Description" wide>
                                {template.template_description ?? <NotSet />}
                            </Detail>
                            <Detail label="File">
                                <span className="flex flex-wrap items-center gap-2">
                                    <Tag variant="outline">{template.file_extension}</Tag>
                                    <span className="min-w-0 wrap-anywhere">
                                        {template.file_name}
                                    </span>
                                </span>
                            </Detail>
                            <Detail label="Uploaded by">
                                {template.uploaded_by_name ?? <NotSet />}
                            </Detail>
                            <Detail label="Created">
                                {formatDateTime(template.created_at) || <NotSet />}
                            </Detail>
                            <Detail label="Updated">
                                {formatDateTime(template.updated_at) || <NotSet />}
                            </Detail>
                            {deleted ? (
                                <Detail label="Deleted">
                                    {formatDateTime(template.deleted_at) || <NotSet />}
                                </Detail>
                            ) : null}
                        </dl>
                    </CardContent>
                </Card>
            </section>

            <CrudDialog
                open={deleteOpen}
                onOpenChange={(open) => {
                    if (!open && !deletePending) {
                        setDeleteOpen(false);
                    }
                }}
                title={`Delete ${definition.singular}?`}
                description="The template is soft-deleted and can be restored later. Its file is kept."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={deletePending}
                error={deleteError}
                finalFocus={wasDeleted ? detailsRef : undefined}
                onConfirm={confirmDelete}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    {template.template_name}
                </p>
            </CrudDialog>
        </div>
    );
}
