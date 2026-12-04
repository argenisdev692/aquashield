import { router } from '@inertiajs/react';
import { Lightbulb, Pencil, Plus, Trash2, Wand2 } from 'lucide-react';
import { useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardAction,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import { cn } from '@/lib/utils';
import { platformOptions } from '@/Modules/SocialMedia/schemas/socialMedia';
import IdeaEditDialog, { type Idea } from './IdeaEditDialog';
import ManualIdeaSheet from './ManualIdeaSheet';

interface IdeaBankProps {
    ideas: Idea[];
    canCreate: boolean;
    canUpdate: boolean;
    canDelete: boolean;
    selectedUuid: string | null;
    onSelect: (idea: Idea) => void;
    /** Empty bank: send focus back to the generator it points at. */
    onJumpToGenerator: () => void;
    onDirtyChange: (source: string, dirty: boolean) => void;
}

const platformLabel = (platform: string | null): string =>
    platform === null
        ? ''
        : (platformOptions.find((option) => option.value === platform)?.label ?? platform);

/**
 * The saved-ideas panel. It is deliberately a library, not a second form: the
 * AI generator and the selected idea's brief live in the main column, while
 * this card owns selection, edit, delete and the manual-idea drawer.
 */
export default function IdeaBank({
    ideas,
    canCreate,
    canUpdate,
    canDelete,
    selectedUuid,
    onSelect,
    onJumpToGenerator,
    onDirtyChange,
}: IdeaBankProps) {
    const [manualOpen, setManualOpen] = useState(false);
    // A new key per opening: no field, error or attempt survives the last one.
    const [manualSession, setManualSession] = useState(0);
    const [pendingDelete, setPendingDelete] = useState<Idea | null>(null);
    const [pendingEdit, setPendingEdit] = useState<Idea | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);

    const confirmDelete = (): void => {
        if (pendingDelete === null || deleting) {
            return;
        }

        setDeleting(true);
        setDeleteError(null);

        router.delete(`/social-media/ideas/${pendingDelete.uuid}`, {
            preserveScroll: true,
            onError: (errors: Record<string, string>) =>
                setDeleteError(Object.values(errors)[0] ?? 'The idea could not be deleted.'),
            onHttpException: (response: { status: number }) => {
                setDeleteError(httpErrorCopy(response.status));

                return false;
            },
            onNetworkError: () => {
                setDeleteError(NETWORK_ERROR_COPY);

                return false;
            },
            onSuccess: () => {
                setPendingDelete(null);
                router.reload({ only: ['ideas'] });
            },
            onFinish: () => setDeleting(false),
        });
    };

    return (
        <Card className="[--card-spacing:--spacing(6)]">
            <CardHeader>
                <CardTitle role="heading" aria-level={2} className="flex items-center gap-2">
                    <Lightbulb className="size-4 text-aq-accent" aria-hidden="true" />
                    Idea Bank
                    <span className="text-sm font-normal text-surface-500 dark:text-surface-300">
                        {ideas.length}
                    </span>
                </CardTitle>
                <CardDescription>
                    Saved ideas &amp; selections. Pick one to preview, edit or generate its package.
                </CardDescription>

                {canCreate ? (
                    <CardAction>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                setManualSession((session) => session + 1);
                                setManualOpen(true);
                            }}
                        >
                            <Plus className="size-3.5" aria-hidden="true" />
                            Add manually
                        </Button>
                    </CardAction>
                ) : null}
            </CardHeader>

            <CardContent>
                {ideas.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed border-aq-content-line px-6 py-10 text-center">
                        <span className="grid size-12 place-items-center rounded-full bg-aq-accent/10">
                            <Lightbulb className="size-6 text-aq-accent" aria-hidden="true" />
                        </span>
                        <p className="font-medium text-surface-900 dark:text-surface-0">
                            Your idea bank is empty
                        </p>
                        <p className="max-w-xs text-sm text-surface-600 dark:text-surface-300">
                            Generate a batch with the AI Idea Generator, or add your own angle
                            manually.
                        </p>
                        {canCreate ? (
                            <Button type="button" size="sm" onClick={onJumpToGenerator}>
                                <Wand2 className="size-3.5" aria-hidden="true" />
                                Generate ideas to get started
                            </Button>
                        ) : null}
                    </div>
                ) : (
                    <ul className="aq-scroll-quiet flex max-h-[32rem] flex-col gap-2 overflow-y-auto pe-1">
                        {ideas.map((idea) => {
                            const isSelected = selectedUuid === idea.uuid;

                            return (
                                <li
                                    key={idea.uuid}
                                    className={cn(
                                        'rounded-lg border bg-surface-50 p-3 transition-colors dark:bg-surface-900',
                                        isSelected
                                            ? 'border-aq-accent/60 ring-1 ring-aq-accent/30'
                                            : 'border-aq-content-line hover:border-aq-accent/40',
                                    )}
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <button
                                            type="button"
                                            onClick={() => onSelect(idea)}
                                            className="flex min-w-0 flex-1 flex-col gap-1 rounded-md text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus"
                                        >
                                            <span className="flex flex-wrap items-center gap-2">
                                                <Tag
                                                    variant={
                                                        idea.source === 'ai' ? 'default' : 'outline'
                                                    }
                                                    className="shrink-0 px-1.5 py-0"
                                                >
                                                    {idea.source === 'ai' ? 'AI' : 'Manual'}
                                                </Tag>
                                                {isSelected ? (
                                                    <Tag variant="success">Selected</Tag>
                                                ) : null}
                                                {idea.platform !== null ? (
                                                    <span className="text-xs text-surface-500 dark:text-surface-300">
                                                        {platformLabel(idea.platform)}
                                                    </span>
                                                ) : null}
                                                {idea.funnel_stage !== null ? (
                                                    <span className="text-xs text-surface-500 dark:text-surface-300">
                                                        {idea.funnel_stage.toUpperCase()}
                                                    </span>
                                                ) : null}
                                            </span>
                                            <span className="line-clamp-2 font-medium text-surface-900 dark:text-surface-0">
                                                {idea.title}
                                            </span>
                                            {idea.angle !== null && idea.angle !== '' ? (
                                                <span className="line-clamp-2 text-xs text-surface-600 dark:text-surface-300">
                                                    {idea.angle}
                                                </span>
                                            ) : null}
                                        </button>

                                        <div className="flex shrink-0 items-center gap-1">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant={isSelected ? 'default' : 'outline'}
                                                aria-pressed={isSelected}
                                                aria-label={
                                                    isSelected
                                                        ? `${idea.title} is selected`
                                                        : `Use ${idea.title}`
                                                }
                                                onClick={() => onSelect(idea)}
                                            >
                                                {isSelected ? 'Selected' : 'Use'}
                                            </Button>
                                            {canUpdate ? (
                                                <Button
                                                    type="button"
                                                    size="icon-sm"
                                                    variant="ghost"
                                                    aria-label={`Edit ${idea.title}`}
                                                    onClick={() => setPendingEdit(idea)}
                                                >
                                                    <Pencil
                                                        className="size-3.5"
                                                        aria-hidden="true"
                                                    />
                                                </Button>
                                            ) : null}
                                            {canDelete ? (
                                                <Button
                                                    type="button"
                                                    size="icon-sm"
                                                    variant="ghost"
                                                    aria-label={`Delete ${idea.title}`}
                                                    onClick={() => {
                                                        setDeleteError(null);
                                                        setPendingDelete(idea);
                                                    }}
                                                >
                                                    <Trash2
                                                        className="size-3.5"
                                                        aria-hidden="true"
                                                    />
                                                </Button>
                                            ) : null}
                                        </div>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </CardContent>

            {canCreate ? (
                <ManualIdeaSheet
                    key={manualSession}
                    open={manualOpen}
                    onClose={() => setManualOpen(false)}
                    onDirtyChange={onDirtyChange}
                />
            ) : null}

            {pendingEdit !== null ? (
                <IdeaEditDialog
                    idea={pendingEdit}
                    open={pendingEdit !== null}
                    onClose={() => setPendingEdit(null)}
                />
            ) : null}

            <CrudDialog
                open={pendingDelete !== null}
                onOpenChange={(open) => {
                    if (!open && !deleting) {
                        setPendingDelete(null);
                        setDeleteError(null);
                    }
                }}
                title={`Delete “${pendingDelete?.title ?? 'this idea'}”?`}
                description="The idea leaves your bank. Generated content is not affected."
                confirmLabel="Delete"
                confirmVariant="destructive"
                onConfirm={confirmDelete}
                loading={deleting}
                error={deleteError}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    This action cannot be undone.
                </p>
            </CrudDialog>
        </Card>
    );
}
