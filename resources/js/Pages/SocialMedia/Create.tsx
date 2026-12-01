import { Head, Link, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { UnsavedChangesDialog } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { useUnsavedChangesWarning } from '@/lib/forms';
import { useNavigationGuard } from '@/lib/leave-guard';
import { useSocialMediaStudio } from '@/Modules/SocialMedia/hooks/useSocialMediaStudio';
import GeneratePanel from './components/GeneratePanel';
import IdeaBank from './components/IdeaBank';
import type { Idea } from './components/IdeaEditDialog';

type CreateProps = {
    ideas: Idea[];
    canCreateIdea: boolean;
    canUpdateIdea: boolean;
    canDeleteIdea: boolean;
};

type ActiveGenerationIdea = {
    uuid: string;
    title: string;
};

const ACTIVE_GENERATION_KEY = 'social-media:generation-idea';

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null;

const readActiveGenerationIdea = (): ActiveGenerationIdea | null => {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const raw = window.sessionStorage.getItem(ACTIVE_GENERATION_KEY);

        if (raw === null) {
            return null;
        }

        const parsed: unknown = JSON.parse(raw);

        if (
            !isRecord(parsed) ||
            typeof parsed.uuid !== 'string' ||
            typeof parsed.title !== 'string'
        ) {
            return null;
        }

        return { uuid: parsed.uuid, title: parsed.title };
    } catch {
        return null;
    }
};

export default function SocialMediaCreate() {
    const page = usePage<CreateProps>();
    const { ideas, canCreateIdea, canUpdateIdea, canDeleteIdea } = page.props;
    const studio = useSocialMediaStudio();
    const [activeGenerationIdea, setActiveGenerationIdea] = useState<ActiveGenerationIdea | null>(
        readActiveGenerationIdea,
    );
    const [selectedUuid, setSelectedUuid] = useState<string | null>(
        () => activeGenerationIdea?.uuid ?? ideas[0]?.uuid ?? null,
    );
    const [pendingIdea, setPendingIdea] = useState<Idea | null>(null);
    const [dirtySources, setDirtySources] = useState<Record<string, boolean>>({});

    const selected = ideas.find((idea) => idea.uuid === selectedUuid) ?? ideas[0] ?? null;
    const activeGeneration = studio.generation.data;
    const activeIdea =
        activeGenerationIdea === null
            ? null
            : (ideas.find((idea) => idea.uuid === activeGenerationIdea.uuid) ?? null);
    const selectedIsActiveGeneration = activeGenerationIdea?.uuid === selected?.uuid;

    const markDirty = useCallback((source: string, dirty: boolean) => {
        setDirtySources((current) =>
            current[source] === dirty ? current : { ...current, [source]: dirty },
        );
    }, []);

    const isDirty = Object.values(dirtySources).some(Boolean);
    const navigationGuard = useNavigationGuard(isDirty);
    useUnsavedChangesWarning(isDirty);

    const onGenerationStarted = useCallback((idea: Idea) => {
        setActiveGenerationIdea({ uuid: idea.uuid, title: idea.title });
    }, []);

    const requestSelectIdea = useCallback(
        (idea: Idea): void => {
            if (idea.uuid === selected?.uuid) {
                return;
            }

            if (dirtySources.generate === true) {
                setPendingIdea(idea);

                return;
            }

            setSelectedUuid(idea.uuid);
            studio.start.reset();
        },
        [dirtySources.generate, selected?.uuid, studio],
    );

    const dismissGeneration = useCallback(() => {
        studio.reset();
        setActiveGenerationIdea(null);
    }, [studio]);

    useEffect(() => {
        try {
            if (activeGenerationIdea === null) {
                window.sessionStorage.removeItem(ACTIVE_GENERATION_KEY);
            } else {
                window.sessionStorage.setItem(
                    ACTIVE_GENERATION_KEY,
                    JSON.stringify(activeGenerationIdea),
                );
            }
        } catch {
            // Private-mode storage can be unavailable; the in-memory state still works.
        }
    }, [activeGenerationIdea]);

    return (
        <AppLayout
            title="New social media content"
            subtitle="Pick a niche idea or add your own, then let the quality loop build the five-platform package."
            actions={
                <Button
                    render={<Link href="/social-media" />}
                    nativeButton={false}
                    variant="outline"
                    size="header"
                >
                    Back to list
                </Button>
            }
        >
            <Head title="New social media content" />

            <div className="flex flex-col gap-6">
                {activeGeneration !== undefined && !selectedIsActiveGeneration ? (
                    <Card>
                        <CardContent className="flex flex-wrap items-center justify-between gap-3 py-4">
                            <div>
                                <p className="text-sm font-medium text-surface-900 dark:text-surface-0">
                                    Generation {activeGeneration.status.replaceAll('_', ' ')}
                                </p>
                                <p className="text-xs text-surface-500 dark:text-surface-300">
                                    “{activeGenerationIdea?.title ?? activeGeneration.topic}”
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Tag
                                    variant={
                                        activeGeneration.status === 'ready'
                                            ? 'success'
                                            : activeGeneration.status === 'needs_review'
                                              ? 'warning'
                                              : 'default'
                                    }
                                >
                                    {activeGeneration.status.replaceAll('_', ' ')}
                                </Tag>
                                {activeIdea !== null ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => requestSelectIdea(activeIdea)}
                                    >
                                        View idea
                                    </Button>
                                ) : null}
                                {activeGeneration.status !== 'generating' ? (
                                    <>
                                        <Button
                                            render={
                                                <Link
                                                    href={`/social-media/${activeGeneration.uuid}/edit`}
                                                />
                                            }
                                            nativeButton={false}
                                            size="sm"
                                        >
                                            Review package
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={dismissGeneration}
                                        >
                                            Dismiss
                                        </Button>
                                    </>
                                ) : null}
                            </div>
                        </CardContent>
                    </Card>
                ) : null}

                <div className="grid gap-6 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,0.9fr)]">
                    <IdeaBank
                        ideas={ideas}
                        canCreate={canCreateIdea}
                        canUpdate={canUpdateIdea}
                        canDelete={canDeleteIdea}
                        selectedUuid={selected?.uuid ?? null}
                        studio={studio}
                        onSelect={requestSelectIdea}
                        onDirtyChange={markDirty}
                    />

                    {selected !== null ? (
                        <GeneratePanel
                            key={`${selected.uuid}-${selected.updated_at}`}
                            idea={selected}
                            studio={studio}
                            isGenerationForThisIdea={selectedIsActiveGeneration}
                            onDirtyChange={markDirty}
                            onGenerationStarted={onGenerationStarted}
                            onDismissGeneration={dismissGeneration}
                        />
                    ) : (
                        <Card className="h-fit">
                            <CardHeader>
                                <CardTitle role="heading" aria-level={2}>
                                    Pick an idea
                                </CardTitle>
                                <CardDescription>
                                    Generate a batch of AI ideas or add one manually. Selecting an
                                    idea fills the generation form.
                                </CardDescription>
                            </CardHeader>
                        </Card>
                    )}
                </div>
            </div>

            <CrudDialog
                open={pendingIdea !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingIdea(null);
                    }
                }}
                title={`Discard the brief for “${selected?.title ?? 'this idea'}”?`}
                description="Switching ideas replaces the generation form. Your current brief changes will be discarded."
                confirmLabel="Switch idea"
                confirmVariant="destructive"
                onConfirm={() => {
                    if (pendingIdea !== null) {
                        setSelectedUuid(pendingIdea.uuid);
                        studio.start.reset();
                    }

                    setPendingIdea(null);
                }}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    The idea itself and any generated package are not changed.
                </p>
            </CrudDialog>

            <UnsavedChangesDialog guard={navigationGuard} />
        </AppLayout>
    );
}
