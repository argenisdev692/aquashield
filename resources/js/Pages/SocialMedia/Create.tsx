import { Head, Link, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { UnsavedChangesDialog } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { useUnsavedChangesWarning } from '@/lib/forms';
import { useNavigationGuard } from '@/lib/leave-guard';
import { useSocialMediaStudio } from '@/Modules/SocialMedia/hooks/useSocialMediaStudio';
import GeneratePanel from './components/GeneratePanel';
import IdeaBank from './components/IdeaBank';
import IdeaGenerator from './components/IdeaGenerator';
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
    const [scrollToBrief, setScrollToBrief] = useState(false);
    const generatorRef = useRef<HTMLDivElement>(null);
    const briefRef = useRef<HTMLDivElement>(null);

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
            setScrollToBrief(true);
        },
        [dirtySources.generate, selected?.uuid, studio],
    );

    const dismissGeneration = useCallback(() => {
        studio.reset();
        setActiveGenerationIdea(null);
    }, [studio]);

    /**
     * The bank's empty state points at the generator, so it must actually move
     * the user there: scroll the card into view and focus its first real text
     * input, honouring reduced motion.
     */
    const jumpToGenerator = useCallback((): void => {
        const element = generatorRef.current;

        if (element === null) {
            return;
        }

        element.scrollIntoView({
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
                ? 'auto'
                : 'smooth',
            block: 'start',
        });
        element.querySelector<HTMLInputElement>('input[name="niche"]')?.focus({
            preventScroll: true,
        });
    }, []);

    /**
     * Selecting from the bank is the moment the brief becomes relevant. On a
     * narrow viewport it sits below the generator, so bring it into view rather
     * than leaving the user to find it. The bank remains sticky beside it.
     */
    useEffect(() => {
        if (!scrollToBrief) {
            return;
        }

        setScrollToBrief(false);
        briefRef.current?.scrollIntoView({
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
                ? 'auto'
                : 'smooth',
            block: 'start',
        });
    }, [scrollToBrief, selected?.uuid]);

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
            title="Content Studio"
            subtitle="Generate ideas, organize content and create posts for your channels."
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
            <Head title="Content Studio" />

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

                <div className="grid items-start gap-6 xl:grid-cols-12">
                    <div className="flex min-w-0 flex-col gap-6 xl:col-span-8">
                        {canCreateIdea ? (
                            <IdeaGenerator
                                containerRef={generatorRef}
                                studio={studio}
                                onDirtyChange={markDirty}
                            />
                        ) : null}

                        {selected !== null ? (
                            <GeneratePanel
                                key={`${selected.uuid}-${selected.updated_at}`}
                                containerRef={briefRef}
                                idea={selected}
                                studio={studio}
                                isGenerationForThisIdea={selectedIsActiveGeneration}
                                onDirtyChange={markDirty}
                                onGenerationStarted={onGenerationStarted}
                                onDismissGeneration={dismissGeneration}
                            />
                        ) : null}
                    </div>

                    <div className="min-w-0 xl:sticky xl:top-24 xl:col-span-4">
                        <IdeaBank
                            ideas={ideas}
                            canCreate={canCreateIdea}
                            canUpdate={canUpdateIdea}
                            canDelete={canDeleteIdea}
                            selectedUuid={selected?.uuid ?? null}
                            onSelect={requestSelectIdea}
                            onJumpToGenerator={jumpToGenerator}
                            onDirtyChange={markDirty}
                        />
                    </div>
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
                        setScrollToBrief(true);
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
