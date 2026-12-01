// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import SocialMediaEdit from './Edit';

const { router, mutation, guard, formState } = vi.hoisted(() => ({
    router: {
        post: vi.fn<(url: string, data: unknown, options: unknown) => void>(),
        delete: vi.fn<(url: string, options: unknown) => void>(),
        visit: vi.fn<(url: string) => void>(),
    },
    mutation: {
        mutate: vi.fn<(input: unknown, options?: unknown) => void>(),
        isPending: false,
        error: null,
        reset: vi.fn<() => void>(),
    },
    guard: {
        pendingUrl: null,
        confirmLeave: vi.fn<() => void>(),
        cancelLeave: vi.fn<() => void>(),
    },
    formState: { isDirty: false },
}));

const score = {
    value: 82,
    threshold: 70,
    passes: true,
    factors: { hook_strength: 4 },
    explanation: 'Clear hook and CTA.',
};

const content = {
    uuid: '018f0000-0000-7000-8000-000000000001',
    niche: 'Roofing',
    topic: 'Storm season roof inspection',
    angle: 'Prevention',
    hook: 'Storm season is here',
    key_trend: 'Storm prep',
    audience: 'Homeowners',
    business_goal: 'leads',
    brand_voice: 'professional',
    funnel_stage: 'mofu',
    language: 'en',
    provider: 'openai',
    status: 'ready',
    scheduled_at: null,
    published_at: null,
    headline: 'Headline',
    body: 'Body',
    call_to_action: 'Book a call',
    hashtags: ['#roofing'],
    platforms: [
        {
            platform: 'twitter',
            adapted_content: 'A short tweet',
            character_count: 13,
            hashtags: ['#roofing'],
            is_thread: false,
            thread_tweets: [],
            image_url: null,
            image_prompt: 'Prompt',
        },
    ],
    cover_image_url: 'https://cdn.example.test/cover.jpg',
    cover_image_prompt: 'Cover prompt',
    scores: {
        human_writing_index: score,
        virality_score: score,
        engagement_score: score,
        roi_score: score,
        trend_alignment: score,
        all_scores_pass: true,
        overall_average: 82,
    },
    overall_score_avg: 82,
    all_scores_pass: true,
    quality_warning: false,
    quality_warning_message: null,
    is_suspended: false,
    created_at: '2026-11-30T12:00:00+00:00',
    author_name: 'Ana',
} as Modules.SocialMedia.Application.DTOs.SocialMediaContentData;

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href, ...props }: ComponentProps<'a'>) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router,
}));

vi.mock('@/Layouts/AppLayout', () => ({
    default: ({ children }: { title: string; children?: ReactNode }) => <main>{children}</main>,
}));

vi.mock('@/lib/forms', async (importOriginal) => {
    const actual = await importOriginal<typeof import('@/lib/forms')>();

    return {
        ...actual,
        useUnsavedChangesWarning: vi.fn<() => void>(),
        useZodForm: (options: { initial: Record<string, unknown> }) => ({
            form: {
                data: options.initial,
                isDirty: formState.isDirty,
                processing: false,
                put: vi.fn<() => void>(),
                setData: vi.fn<() => void>(),
                setDefaults: vi.fn<() => void>(),
                reset: vi.fn<() => void>(),
                clearErrors: vi.fn<() => void>(),
                transform: vi.fn<() => void>(),
            },
            errors: {},
            fieldError: () => undefined,
            submitAttempts: 0,
            submit: (action: () => void) => action(),
            touch: vi.fn<() => void>(),
            setField: vi.fn<() => void>(),
        }),
    };
});

vi.mock('@/lib/leave-guard', () => ({
    useNavigationGuard: () => guard,
}));

vi.mock('@/Modules/SocialMedia/hooks/useSocialMediaPlatformImage', () => ({
    useSocialMediaPlatformImage: () => mutation,
}));

vi.mock('@/Components/DataTable', () => ({
    CrudDialog: ({
        open,
        title,
        children,
        confirmLabel,
        onConfirm,
    }: {
        open: boolean;
        title?: string;
        children?: ReactNode;
        confirmLabel?: string;
        onConfirm?: () => void;
    }) =>
        open ? (
            <div role="dialog">
                <h2>{title}</h2>
                {children}
                {confirmLabel ? (
                    <button type="button" onClick={onConfirm}>
                        {confirmLabel}
                    </button>
                ) : null}
            </div>
        ) : null,
}));

vi.mock('@/Components/DataTable/CrudDialog', () => ({
    default: ({
        open,
        title,
        children,
        confirmLabel,
        onConfirm,
    }: {
        open: boolean;
        title?: string;
        children?: ReactNode;
        confirmLabel?: string;
        onConfirm?: () => void;
    }) =>
        open ? (
            <div role="dialog">
                <h2>{title}</h2>
                {children}
                {confirmLabel ? (
                    <button type="button" onClick={onConfirm}>
                        {confirmLabel}
                    </button>
                ) : null}
            </div>
        ) : null,
}));

describe('SocialMedia Edit', () => {
    beforeEach(() => {
        formState.isDirty = false;
        vi.clearAllMocks();
    });

    afterEach(cleanup);

    it('renders the cover, quality scores, character guidance and sticky save bar', () => {
        render(<SocialMediaEdit content={content} canUpdate canDelete canRestore canPublish />);

        expect(
            screen.getByRole('img', { name: 'Cover artwork for Storm season roof inspection' }),
        ).toBeTruthy();
        expect(screen.getByText('Scores passed')).toBeTruthy();
        expect(
            screen.getAllByText(
                (_, element) => element?.tagName === 'SPAN' && element.textContent === '82/70',
            ),
        ).toHaveLength(5);
        expect(screen.getByDisplayValue('A short tweet')).toBeTruthy();
        expect(
            screen.getByText(
                (_, element) =>
                    element?.tagName === 'SPAN' &&
                    element.textContent?.includes('13 / 280 characters') === true,
            ),
        ).toBeTruthy();
        expect(screen.getByText('All changes saved')).toBeTruthy();
        expect(screen.getByText('Publish as a thread')).toBeTruthy();
    });

    it('shows the suspended state and restores through the confirmation dialog', () => {
        render(
            <SocialMediaEdit
                content={{ ...content, is_suspended: true }}
                canUpdate
                canDelete
                canRestore
                canPublish
            />,
        );

        expect(screen.getByText('This package is suspended')).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: /Restore package/i }));
        const dialog = screen.getByRole('dialog');
        fireEvent.click(within(dialog).getByRole('button', { name: 'Restore' }));

        expect(router.post).toHaveBeenCalledWith(
            '/social-media/018f0000-0000-7000-8000-000000000001/restore',
            {},
            expect.any(Object),
        );
    });
});
